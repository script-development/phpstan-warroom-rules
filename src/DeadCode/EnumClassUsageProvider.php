<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\TrinaryLogic;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;

/**
 * An enum named as `Kind::class` is handed to a cast, a validation rule or a
 * request, which makes any of its cases out of a stored or a sent value.
 */
final class EnumClassUsageProvider implements MemberUsageProvider
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof ClassConstFetch
            || !$node->class instanceof Name
            || !$node->name instanceof Identifier
            || $node->name->toLowerString() !== 'class') {
            return [];
        }

        $name = $scope->resolveName($node->class);

        if (!$this->reflectionProvider->hasClass($name) || !$this->reflectionProvider->getClass($name)->isBackedEnum()) {
            return [];
        }

        $usages = [];

        foreach ($this->reflectionProvider->getClass($name)->getEnumCases() as $case) {
            $usages[] = new ClassConstantUsage(
                UsageOrigin::createRegular($node, $scope),
                new ClassConstantRef($name, $case->getName(), possibleDescendant: false, isEnumCase: TrinaryLogic::createYes()),
            );
        }

        return $usages;
    }
}
