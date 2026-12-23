<?php

declare(strict_types = 1);

namespace App\Http\Resources\Sealed;

use LogicException;

abstract class SealedResourceData
{
    final public static function from(object $source): static
    {
        self::validateRelationsLoaded($source);

        throw new LogicException('Fixture stub — never invoked.');
    }

    private static function validateRelationsLoaded(object $source): void {}
}

final class SealedSubclass extends SealedResourceData
{
    public const array EAGER_LOAD = ['project'];
}

abstract class BaseBelowTheValidator extends SealedResourceData {}

final class BelowAConfiguredBase extends BaseBelowTheValidator
{
    public const array EAGER_LOAD = ['project'];
}
