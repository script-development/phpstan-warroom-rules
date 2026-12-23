<?php

declare(strict_types = 1);

namespace App\Http\Resources\Layers;

use App\Http\Resources\ResourceData;
use LogicException;

abstract class ValidatingLayer extends ResourceData
{
    final public static function from(array $payload): static
    {
        self::validateRelationsLoaded((object) $payload);

        throw new LogicException('Fixture stub — never invoked.');
    }
}

final class ValidatedByItsLayer extends ValidatingLayer
{
    public const array EAGER_LOAD = ['project'];
}

abstract class OverridableLayer extends ResourceData
{
    public static function from(array $payload): static
    {
        self::validateRelationsLoaded((object) $payload);

        throw new LogicException('Fixture stub — never invoked.');
    }
}

final class BehindAnOverridableLayer extends OverridableLayer
{
    public const array EAGER_LOAD = ['project'];
}

abstract class FinalLayerThatNeverValidates extends ResourceData
{
    final public static function from(array $payload): static
    {
        throw new LogicException('Fixture stub — never invoked.');
    }

    private static function validateRelationsLoaded(object $model): void {}
}

final class BehindAFinalLayerThatNeverValidates extends FinalLayerThatNeverValidates
{
    public const array EAGER_LOAD = ['project'];
}

abstract class FinalHelperLayer extends ResourceData
{
    final public static function from(array $payload): static
    {
        throw new LogicException('Fixture stub — never invoked.');
    }

    final protected static function assertLoaded(object $model): void
    {
        self::validateRelationsLoaded($model);
    }
}

final class BehindAFinalHelperLayer extends FinalHelperLayer
{
    public const array EAGER_LOAD = ['project'];
}

abstract class UpperCaseFromLayer extends ResourceData
{
    final public static function FROM(array $payload): static
    {
        self::validateRelationsLoaded((object) $payload);

        throw new LogicException('Fixture stub — never invoked.');
    }
}

final class BehindAnUpperCaseFromLayer extends UpperCaseFromLayer
{
    public const array EAGER_LOAD = ['project'];
}

abstract class ClosureOnlyLayer extends ResourceData
{
    final public static function from(array $payload): static
    {
        $validate = static fn(object $model) => self::validateRelationsLoaded($model);

        throw new LogicException('Fixture stub — never invoked.');
    }
}

final class BehindAClosureOnlyLayer extends ClosureOnlyLayer
{
    public const array EAGER_LOAD = ['project'];
}
