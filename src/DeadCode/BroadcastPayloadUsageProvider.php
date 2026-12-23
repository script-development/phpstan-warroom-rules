<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

/**
 * An event without `broadcastWith()` broadcasts its public properties as the
 * payload, so the broadcaster reads each one.
 */
final class BroadcastPayloadUsageProvider extends ReflectionBasedMemberUsageProvider
{
    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        $event = $property->getDeclaringClass();

        if (!$property->isPublic() || !$event->implementsInterface(ShouldBroadcast::class) || $event->hasMethod('broadcastWith')) {
            return null;
        }

        return VirtualUsageData::withNote('Broadcast payload property');
    }
}
