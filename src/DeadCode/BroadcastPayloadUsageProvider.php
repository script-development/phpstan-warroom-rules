<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

/**
 * An event without `broadcastWith()` broadcasts its public properties as the
 * payload, inherited ones included, so the broadcaster reads each one.
 */
final class BroadcastPayloadUsageProvider implements MemberUsageProvider
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof Class_ || $node->namespacedName === null) {
            return [];
        }

        $event = $this->reflectionProvider->getClass($node->namespacedName->toString())->getNativeReflection();

        if (!$event->implementsInterface(ShouldBroadcast::class) || $event->hasMethod('broadcastWith')) {
            return [];
        }

        $usages = [];

        foreach ($event->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $usages[] = new ClassPropertyUsage(
                UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Broadcast payload property')),
                new ClassPropertyRef($property->getDeclaringClass()->getName(), $property->getName(), possibleDescendant: false),
                AccessType::READ,
            );
        }

        return $usages;
    }
}
