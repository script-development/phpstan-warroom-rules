<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Collectors;

use Illuminate\Console\Command;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ReflectionProvider;

use function in_array;

/**
 * Records, for each method of a console command class, which methods its body
 * calls on `$this` and on `parent`, for `ForbidDeadCommandParametersRule` to
 * follow from the constructor to `specifyParameters()`. PHPStan reads a trait's
 * method in the context of the class using it, only when the trait's file is
 * analysed, and not when the class shadows it.
 *
 * Row: class, lower-cased method, `$this` calls, `parent::` calls. A `self::`
 * or `static::` call counts as a `$this` call.
 *
 * @implements Collector<ClassMethod, array{string, string, list<string>, list<string>}>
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

        $onThis = [];
        $onParent = [];

        foreach ((new NodeFinder)->find($node->stmts ?? [], static fn(Node $inner): bool => $inner instanceof CallLike) as $call) {
            if ($call instanceof MethodCall && $call->name instanceof Identifier) {
                if ($call->var instanceof Variable && $call->var->name === 'this') {
                    $onThis[] = $call->name->toLowerString();
                }

                continue;
            }

            if (!$call instanceof StaticCall || !$call->name instanceof Identifier || !$call->class instanceof Name) {
                continue;
            }

            $target = $call->class->toLowerString();

            if ($target === 'parent') {
                $onParent[] = $call->name->toLowerString();
            } elseif (in_array($target, ['self', 'static'], true)) {
                $onThis[] = $call->name->toLowerString();
            }
        }

        return [
            $class->getName(),
            $node->name->toLowerString(),
            $onThis,
            $onParent,
        ];
    }
}
