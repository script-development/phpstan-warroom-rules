<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

/**
 * Laravel's container calls a constructor wherever the class is a parameter's
 * type. A class that nobody asks for is reported on its other methods.
 */
final class ConstructorUsageProvider extends ReflectionBasedMemberUsageProvider
{
    protected function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        return $method->isConstructor() ? VirtualUsageData::withNote('Called by the container') : null;
    }
}
