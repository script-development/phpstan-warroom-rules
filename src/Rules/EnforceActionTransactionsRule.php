<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Log\LogManager;
use Illuminate\Mail\Mailer;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Psr\Log\LoggerInterface;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function in_array;
use function is_array;
use function is_string;

/**
 * Enforces that Action classes with multiple write operations wrap them in a database transaction.
 *
 * Detects method calls like save(), create(), delete(), sync(), etc. in execute().
 * If 2+ write operations are found and no ->transaction() call is present, an error is reported.
 * Calls on non-database properties (e.g. FilesystemManager::delete()) are excluded via constructor type analysis,
 * the declared type matched by subtype, and so are calls one hop past a manager's store accessor
 * ($this->filesystemManager->disk()->delete(), $this->cacheManager->store()->delete()).
 *
 * An Action that runs inside its caller's transaction passes when execute() opens by refusing to run outside one:
 * its first statement is an if testing transactionLevel() === 0, as the house style writes it, on a receiver declared
 * as a database connection (a ConnectionInterface property or parameter, or a model's getConnection()), whose branch
 * ends in a throw and makes no write.
 * Saying so in a comment or docblock is not enough, since nothing then stops a caller without a transaction.
 *
 * Doctrine source: ADR-0011 (Action Class Architecture).
 *
 * @implements Rule<Class_>
 */
final class EnforceActionTransactionsRule implements Rule
{
    /** Lower-case: PHP dispatches method names case-insensitively, and the call's identifier is folded before the lookup (WR-1291). */
    private const array WRITE_METHODS = [
        'save',
        'savequietly',
        'create',
        'update',
        'delete',
        'forcedelete',
        'sync',
        'attach',
        'detach',
        'insert',
        'upsert',
        'updateorcreate',
        'firstorcreate',
        'push',
        'restore',
        'toggle',
        'syncwithoutdetaching',
        'syncwithpivotvalues',
    ];

    /**
     * Constructor parameter types that are NOT database-related.
     * Write-like method calls (e.g. delete()) on these types, or a subtype of one, are excluded from the count.
     */
    private const array NON_DATABASE_TYPES = [
        FilesystemManager::class,
        Filesystem::class,
        Repository::class,
        \Illuminate\Contracts\Cache\Repository::class,
        CacheFactory::class,
        LogManager::class,
        LoggerInterface::class,
        Mailer::class,
        \Illuminate\Contracts\Mail\Mailer::class,
    ];

    /** A manager's accessors that return one of its stores, so a write on what they return is not a database write. */
    private const array MANAGER_ACCESSOR_METHODS = [
        FilesystemFactory::class => ['disk', 'drive'],
        CacheFactory::class => ['store', 'driver'],
    ];

    private const string TRANSACTION_LEVEL_METHOD = 'transactionlevel';

    public function getNodeType(): string
    {
        return Class_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null || !NamespacePrefix::contains(NamespacePrefix::ACTIONS, $namespace)) {
            return [];
        }

        $executeMethod = $node->getMethod('execute');

        if ($executeMethod === null || $executeMethod->stmts === null) {
            return [];
        }

        $propertyTypes = $this->getConstructorPropertyTypes($node);
        $writeCount = $this->countWriteCalls($executeMethod, $propertyTypes);
        $hasTransaction = $this->hasTransactionCall($executeMethod);

        if ($writeCount >= 2 && !$hasTransaction && !$this->opensWithTransactionGuard($executeMethod, $propertyTypes, $scope)) {
            return [
                RuleErrorBuilder::message(
                    "Action has {$writeCount} write operations without a database transaction. "
                    . 'Inject ConnectionInterface and wrap writes in $this->connection->transaction().',
                )
                    ->identifier('enforceActionTransactions.missingTransaction')
                    ->line($executeMethod->getStartLine())
                    ->build(),
            ];
        }

        return [];
    }

    /**
     * @param array<string, string> $propertyTypes
     */
    private function countWriteCalls(ClassMethod $method, array $propertyTypes): int
    {
        return $this->countWritesIn($method->stmts ?? [], $propertyTypes);
    }

    /**
     * @param array<Node>           $nodes
     * @param array<string, string> $propertyTypes
     */
    private function countWritesIn(array $nodes, array $propertyTypes): int
    {
        $count = 0;
        $this->walkNodes($nodes, function(Node $node) use (&$count, $propertyTypes): void {
            if (
                $node instanceof MethodCall
                && $node->name instanceof Identifier
                && in_array($node->name->toLowerString(), self::WRITE_METHODS, true)
                && !$this->isOnNonDatabaseReceiver($node->var, $propertyTypes)
            ) {
                $count++;
            }
        });

        return $count;
    }

    /**
     * @param array<string, string> $propertyTypes
     */
    private function isOnNonDatabaseReceiver(Expr $receiver, array $propertyTypes): bool
    {
        if ($receiver instanceof MethodCall && $receiver->name instanceof Identifier) {
            return $this->isAManagersStore($receiver->var, $receiver->name, $propertyTypes);
        }

        $type = $this->propertyType($receiver, $propertyTypes);

        if ($type === null) {
            return false;
        }

        foreach (self::NON_DATABASE_TYPES as $nonDatabaseType) {
            if (self::isSubtypeOf($type, $nonDatabaseType)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $propertyTypes
     */
    private function isAManagersStore(Expr $manager, Identifier $accessor, array $propertyTypes): bool
    {
        $managerType = $this->propertyType($manager, $propertyTypes);

        if ($managerType === null) {
            return false;
        }

        foreach (self::MANAGER_ACCESSOR_METHODS as $managerClass => $accessors) {
            if (self::isSubtypeOf($managerType, $managerClass) && in_array($accessor->toLowerString(), $accessors, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $propertyTypes
     */
    private function propertyType(Expr $expr, array $propertyTypes): ?string
    {
        if (
            !$expr instanceof PropertyFetch
            || !$expr->var instanceof Variable
            || $expr->var->name !== 'this'
            || !$expr->name instanceof Identifier
        ) {
            return null;
        }

        return $propertyTypes[$expr->name->toString()] ?? null;
    }

    private static function isSubtypeOf(string $type, string $parent): bool
    {
        return (new ObjectType($parent))->isSuperTypeOf(new ObjectType($type))->yes();
    }

    /**
     * @return array<string, string>
     */
    private function getConstructorPropertyTypes(Class_ $node): array
    {
        $constructor = $node->getMethod('__construct');

        if (!$constructor instanceof ClassMethod) {
            return [];
        }

        $propertyTypes = [];

        foreach ($constructor->getParams() as $param) {
            if (!$param->type instanceof Name) {
                continue;
            }

            if (!$param->var instanceof Variable) {
                continue;
            }

            if (!is_string($param->var->name)) {
                continue;
            }

            $propertyTypes[$param->var->name] = $param->type->toString();
        }

        return $propertyTypes;
    }

    /**
     * @param array<string, string> $propertyTypes
     */
    private function opensWithTransactionGuard(ClassMethod $method, array $propertyTypes, Scope $scope): bool
    {
        $first = $method->stmts[0] ?? null;

        if (!$first instanceof If_ || !$this->testsForNoTransaction($first->cond, $method, $propertyTypes, $scope)) {
            return false;
        }

        $last = end($first->stmts);

        return $last instanceof Expression
            && $last->expr instanceof Throw_
            && $this->countWritesIn($first->stmts, $propertyTypes) === 0;
    }

    /**
     * @param array<string, string> $propertyTypes
     */
    private function testsForNoTransaction(Expr $condition, ClassMethod $method, array $propertyTypes, Scope $scope): bool
    {
        if (
            !$condition instanceof Identical
            || !$condition->left instanceof MethodCall
            || !$condition->left->name instanceof Identifier
            || $condition->left->name->toLowerString() !== self::TRANSACTION_LEVEL_METHOD
            || !$condition->right instanceof Int_
            || $condition->right->value !== 0
        ) {
            return false;
        }

        $receiver = $this->declaredType($condition->left->var, $method, $propertyTypes, $scope);

        return $receiver !== null && (new ObjectType(ConnectionInterface::class))->isSuperTypeOf($receiver)->yes();
    }

    /**
     * The type an expression has by declaration alone: a constructor
     * property, a parameter of the method, or a method called on either,
     * through its declared return type. A rule on the class sees no
     * expression types inside a method, so this is the reading it has.
     *
     * @param array<string, string> $propertyTypes
     */
    private function declaredType(Expr $expr, ClassMethod $method, array $propertyTypes, Scope $scope): ?Type
    {
        if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
            $callee = $this->declaredType($expr->var, $method, $propertyTypes, $scope);

            if ($callee === null || !$callee->hasMethod($expr->name->toString())->yes()) {
                return null;
            }

            return ParametersAcceptorSelector::combineAcceptors(
                $callee->getMethod($expr->name->toString(), $scope)->getVariants(),
            )->getReturnType();
        }

        $property = $this->propertyType($expr, $propertyTypes);

        if ($property !== null) {
            return new ObjectType($property);
        }

        if (!$expr instanceof Variable || !is_string($expr->name)) {
            return null;
        }

        foreach ($method->getParams() as $param) {
            if ($param->var instanceof Variable && $param->var->name === $expr->name && $param->type instanceof Name) {
                return new ObjectType($param->type->toString());
            }
        }

        return null;
    }

    private function hasTransactionCall(ClassMethod $method): bool
    {
        $found = false;
        $this->walkNodes($method->stmts ?? [], function(Node $node) use (&$found): void {
            if (
                $node instanceof MethodCall
                && $node->name instanceof Identifier
                && $node->name->toLowerString() === 'transaction'
            ) {
                $found = true;
            }
        });

        return $found;
    }

    /**
     * @param array<int|string, Node> $nodes
     */
    private function walkNodes(array $nodes, callable $callback): void
    {
        foreach ($nodes as $node) {
            $callback($node);

            foreach ($node->getSubNodeNames() as $name) {
                $subNode = $node->{$name};

                if ($subNode instanceof Node) {
                    $this->walkNodes([$subNode], $callback);
                } elseif (is_array($subNode)) {
                    $this->walkNodes(
                        array_filter($subNode, static fn(mixed $item): bool => $item instanceof Node),
                        $callback,
                    );
                }
            }
        }
    }
}
