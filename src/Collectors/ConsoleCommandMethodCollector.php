<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Collectors;

use Illuminate\Console\Command;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ReflectionProvider;

use function is_array;

/**
 * Records, for each method of a console command class, which methods its body
 * calls on `$this` or `static::`, on `self::` and on `parent::`, for
 * `ForbidDeadCommandParametersRule` to follow from the constructor to
 * `specifyParameters()`. PHPStan reads a trait's method in the context of the
 * class using it, only when the trait's file is analysed, and not when the
 * class shadows it. Calls inside a closure, a nested function or an anonymous
 * class are not the method's own.
 *
 * Row: class, lower-cased method, `$this` calls, `self::` calls, `parent::`
 * calls, and whether the method assigns `$this->signature` before it calls
 * `parent::__construct()`.
 *
 * @implements Collector<ClassMethod, array{string, string, list<string>, list<string>, list<string>, bool}>
 */
final readonly class ConsoleCommandMethodCollector implements Collector
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $scope->getClassReflection();

        if ($class === null || !$this->reflectionProvider->hasClass(Command::class)) {
            return null;
        }

        if (!$class->isSubclassOfClass($this->reflectionProvider->getClass(Command::class))) {
            return null;
        }

        $calls = ['this' => [], 'self' => [], 'parent' => []];

        foreach ($node->stmts ?? [] as $stmt) {
            $this->collectCalls($stmt, $calls);
        }

        return [
            $class->getName(),
            $node->name->toLowerString(),
            $calls['this'],
            $calls['self'],
            $calls['parent'],
            $this->assignsSignatureFirst($node->stmts ?? []),
        ];
    }

    /**
     * @param array{this: list<string>, self: list<string>, parent: list<string>} $calls
     */
    private function collectCalls(Node $node, array &$calls): void
    {
        if ($node instanceof FunctionLike) {
            return;
        }

        if ($node instanceof MethodCall && $node->name instanceof Identifier && $node->var instanceof Variable && $node->var->name === 'this') {
            $calls['this'][] = $node->name->toLowerString();
        } elseif ($node instanceof StaticCall && $node->name instanceof Identifier && $node->class instanceof Name) {
            $target = $node->class->toLowerString();

            if ($target === 'static') {
                $calls['this'][] = $node->name->toLowerString();
            } elseif ($target === 'self' || $target === 'parent') {
                $calls[$target][] = $node->name->toLowerString();
            }
        }

        foreach ($node->getSubNodeNames() as $name) {
            $sub = $node->{$name};

            foreach (is_array($sub) ? $sub : [$sub] as $child) {
                if ($child instanceof Node) {
                    $this->collectCalls($child, $calls);
                }
            }
        }
    }

    /**
     * `Command::__construct()` reads `$this->signature` when it runs, so a
     * signature assigned before the parent call counts; one assigned after it
     * comes too late. Only top-level statements before `parent::__construct()`
     * are read.
     *
     * @param array<Node\Stmt> $stmts
     */
    private function assignsSignatureFirst(array $stmts): bool
    {
        foreach ($stmts as $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }

            $expr = $stmt->expr;

            if (
                $expr instanceof StaticCall
                && $expr->class instanceof Name
                && $expr->class->toLowerString() === 'parent'
                && $expr->name instanceof Identifier
                && $expr->name->toLowerString() === '__construct'
            ) {
                return false;
            }

            if (
                $expr instanceof Assign
                && $expr->var instanceof PropertyFetch
                && $expr->var->var instanceof Variable
                && $expr->var->var->name === 'this'
                && $expr->var->name instanceof Identifier
                && $expr->var->name->name === 'signature'
                && !($expr->expr instanceof ConstFetch && $expr->expr->name->toLowerString() === 'null')
            ) {
                return true;
            }
        }

        return false;
    }
}
