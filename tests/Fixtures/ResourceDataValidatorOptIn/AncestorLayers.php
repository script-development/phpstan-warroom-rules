<?php

declare(strict_types = 1);

namespace App\Http\Resources\Layers;

use App\Http\Resources\ResourceData;
use LogicException;

abstract class ValidatingLayer extends ResourceData
{
    final public static function fromModel(object $model): static
    {
        self::validateRelationsLoaded($model);

        throw new LogicException('Fixture stub — never invoked.');
    }
}

final class ValidatedByItsLayer extends ValidatingLayer
{
    public const array EAGER_LOAD = ['project'];
}

abstract class OverridableLayer extends ResourceData
{
    public static function fromModel(object $model): static
    {
        self::validateRelationsLoaded($model);

        throw new LogicException('Fixture stub — never invoked.');
    }
}

final class BehindAnOverridableLayer extends OverridableLayer
{
    public const array EAGER_LOAD = ['project'];
}

abstract class FinalLayerThatNeverValidates extends ResourceData
{
    final public static function fromModel(object $model): static
    {
        throw new LogicException('Fixture stub — never invoked.');
    }

    private static function validateRelationsLoaded(object $model): void {}
}

final class BehindAFinalLayerThatNeverValidates extends FinalLayerThatNeverValidates
{
    public const array EAGER_LOAD = ['project'];
}
