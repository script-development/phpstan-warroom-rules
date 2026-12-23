<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Collectors;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ScriptDevelopment\PhpstanWarroomRules\Support\ResourceDataBaseClass;

use function array_filter;
use function in_array;
use function is_array;

/**
 * Records, for `EnforceResourceDataValidatorOptInRule`, each class that
 * declares a final `from()` calling `validateRelationsLoaded()`, and each class
 * the rule reports unless one of its ancestors is such a class.
 *
 * @phpstan-type Candidate array{constants: list<string>, ancestors: list<string>, line: int}
 * @phpstan-type Collected array{class: string, validatesInFinalFrom: bool, candidate: Candidate|null}
 *
 * @implements Collector<InClassNode, Collected>
 */
final class ResourceDataValidatorCollector implements Collector
{
    private const array TARGET_CONSTANTS = [
        'EAGER_LOAD',
        'EAGER_LOAD_COUNT',
        'EAGER_LOAD_SUM',
    ];

    /** `validateRelationsLoaded`, lower-case because the call is matched folded. */
    private const string VALIDATOR_METHOD_NAME = 'validaterelationsloaded';

    /** `from`, lower-case because the method name is matched folded. */
    private const string FACTORY_METHOD_NAME = 'from';

    private string $resourceDataBaseClass;

    public function __construct(
        private ReflectionProvider $reflectionProvider,
        ?string $resourceDataBaseClass = null,
    ) {
        $this->resourceDataBaseClass = ResourceDataBaseClass::resolve($reflectionProvider, $resourceDataBaseClass);
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $classNode = $node->getOriginalNode();

        if (!$classNode instanceof Class_) {
            return null;
        }

        $classReflection = $node->getClassReflection();
        $validatesInFinalFrom = $this->callsValidator($classNode, finalFromOnly: true);
        $candidate = $this->candidate($classNode, $classReflection);

        if (!$validatesInFinalFrom && $candidate === null) {
            return null;
        }

        return [
            'class' => $classReflection->getName(),
            'validatesInFinalFrom' => $validatesInFinalFrom,
            'candidate' => $candidate,
        ];
    }

    /**
     * @return Candidate|null
     */
    private function candidate(Class_ $classNode, ClassReflection $classReflection): ?array
    {
        if ($classNode->isAbstract() || !$this->extendsResourceDataBase($classReflection)) {
            return null;
        }

        $constants = $this->declaredAggregateConstants($classNode);

        if ($constants === [] || $this->callsValidator($classNode, finalFromOnly: false)) {
            return null;
        }

        return [
            'constants' => $constants,
            'ancestors' => $this->ancestorsUpToTheBase($classReflection),
            'line' => $classNode->getStartLine(),
        ];
    }

    /**
     * Inheritance gate: the class must be a (transitive) subclass of the
     * configured base FQCN. Uses PHPStan reflection — handles intermediate
     * abstract layers and namespace-relative `extends` clauses. Short-name
     * collisions in unrelated namespaces do not match.
     *
     * Resolves the configured base FQCN to a `ClassReflection` and calls
     * `isSubclassOfClass()` (the non-deprecated form; `isSubclassOf(string)`
     * is `@deprecated` in PHPStan 2.2+ and removed in 3.x). When the base
     * class is absent from the analysed tree (`hasClass()` false) the method
     * returns `false` — reproducing the deprecated string form's own no-op
     * exactly (its body is `if (!hasClass($fqcn)) return false;`). This is the
     * load-bearing "consumers analysing non-Laravel trees are unaffected"
     * guarantee: a tree with no `App\Http\Resources\ResourceData` never fires
     * the rule.
     */
    private function extendsResourceDataBase(ClassReflection $classReflection): bool
    {
        if ($classReflection->getName() === $this->resourceDataBaseClass) {
            return false;
        }

        if (!$this->reflectionProvider->hasClass($this->resourceDataBaseClass)) {
            return false;
        }

        return $classReflection->isSubclassOfClass(
            $this->reflectionProvider->getClass($this->resourceDataBaseClass),
        );
    }

    /**
     * @return list<string>
     */
    private function ancestorsUpToTheBase(ClassReflection $classReflection): array
    {
        $ancestors = [];

        foreach ($classReflection->getParents() as $parent) {
            $ancestors[] = $parent->getName();

            if ($parent->getName() === $this->resourceDataBaseClass) {
                break;
            }
        }

        return $ancestors;
    }

    /**
     * Returns short names of TARGET_CONSTANTS declared on this class with a
     * non-empty array value. Inherited constants are skipped — only own
     * declarations on this class create the obligation.
     *
     * @return list<string>
     */
    private function declaredAggregateConstants(Class_ $node): array
    {
        $declared = [];

        foreach ($node->stmts as $stmt) {
            if (!$stmt instanceof ClassConst) {
                continue;
            }

            foreach ($stmt->consts as $const) {
                $name = $const->name->toString();

                if (!in_array($name, self::TARGET_CONSTANTS, true)) {
                    continue;
                }

                if (!$const->value instanceof Array_) {
                    continue;
                }

                if ($const->value->items === []) {
                    continue;
                }

                $declared[] = $name;
            }
        }

        return $declared;
    }

    /**
     * Walks every method in the class body, or only a final `from()`, looking
     * for a method-call or static-call to `validateRelationsLoaded`. Only the
     * call's *name* is checked — any receiver shape (`self::`, `static::`,
     * `$this->`, `parent::`, `Foo::`) suffices, mirroring the source-of-truth
     * kendo arch test's permissive matcher. A call inside a closure, arrow
     * function, nested function or anonymous class method is not read: the
     * method may never run it.
     */
    private function callsValidator(Class_ $node, bool $finalFromOnly): bool
    {
        $found = false;

        foreach ($node->stmts as $stmt) {
            if (!$stmt instanceof ClassMethod) {
                continue;
            }

            if ($stmt->stmts === null || ($finalFromOnly && (!$stmt->isFinal() || $stmt->name->toLowerString() !== self::FACTORY_METHOD_NAME))) {
                continue;
            }

            $this->walkNodes($stmt->stmts, function(Node $inner) use (&$found): void {
                if ($found) {
                    return;
                }

                if (
                    $inner instanceof MethodCall
                    && $inner->name instanceof Identifier
                    && $inner->name->toLowerString() === self::VALIDATOR_METHOD_NAME
                ) {
                    $found = true;

                    return;
                }

                if (
                    $inner instanceof StaticCall
                    && $inner->name instanceof Identifier
                    && $inner->name->toLowerString() === self::VALIDATOR_METHOD_NAME
                ) {
                    $found = true;
                }
            });

            if ($found) {
                return true;
            }
        }

        return false;
    }

    /**
     * Recursively walk a list of nodes, invoking `$callback` on each one.
     * Mirrors `EnforceActionTransactionsRule::walkNodes()` /
     * `EnforceAuditSnapshotOnRetryRule::walkNodes()` for parity.
     *
     * @param array<int|string, Node|null> $nodes
     */
    private function walkNodes(array $nodes, callable $callback): void
    {
        foreach ($nodes as $node) {
            if (!$node instanceof Node || $node instanceof FunctionLike) {
                continue;
            }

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
