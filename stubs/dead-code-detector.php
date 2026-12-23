<?php

declare(strict_types = 1);

/**
 * The surface of shipmonk/dead-code-detector that `src/DeadCode/` uses. The
 * package is suggested, not required, so the production tree analysed by
 * `check-production-tree` lacks it. Signatures follow the version pinned in
 * `require-dev`; keep them in step when that pin moves.
 */

namespace ShipMonk\PHPStan\DeadCode\Graph;

use PhpParser\Node;
use PHPStan\Analyser\Scope;

abstract class ClassMemberUsage {}

final class ClassMethodUsage extends ClassMemberUsage
{
    public function __construct(UsageOrigin $origin, ClassMethodRef $callee) {}
}

final class ClassMethodRef
{
    public function __construct(?string $className, ?string $methodName, bool $possibleDescendant) {}
}

final class UsageOrigin
{
    public static function createRegular(Node $node, Scope $scope): self {}
}

namespace ShipMonk\PHPStan\DeadCode\Provider;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use ReflectionMethod;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMemberUsage;

interface MemberUsageProvider
{
    /**
     * @return list<ClassMemberUsage>
     */
    public function getUsages(Node $node, Scope $scope): array;
}

abstract class ReflectionBasedMemberUsageProvider implements MemberUsageProvider
{
    public function getUsages(Node $node, Scope $scope): array {}

    protected function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData {}

    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData {}
}

final class VirtualUsageData
{
    public static function withNote(string $note): self {}
}
