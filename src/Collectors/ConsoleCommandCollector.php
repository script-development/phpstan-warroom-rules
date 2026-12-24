<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Collectors;

use Illuminate\Console\Command;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ReflectionProvider;

/**
 * Records each concrete console command class this run analyses, with the line
 * of its declaration, for `ForbidDeadCommandParametersRule`.
 *
 * @implements Collector<InClassNode, array{string, int}>
 */
final readonly class ConsoleCommandCollector implements Collector
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();

        if ($class->isAbstract() || $class->isAnonymous() || !$this->reflectionProvider->hasClass(Command::class)) {
            return null;
        }

        if (!$class->isSubclassOfClass($this->reflectionProvider->getClass(Command::class))) {
            return null;
        }

        return [$class->getName(), $node->getStartLine()];
    }
}
