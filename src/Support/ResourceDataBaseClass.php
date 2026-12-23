<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Support;

use InvalidArgumentException;
use PHPStan\Reflection\ReflectionProvider;

use function sprintf;

final class ResourceDataBaseClass
{
    public const string DEFAULT = 'App\Http\Resources\ResourceData';

    /**
     * @throws InvalidArgumentException
     */
    public static function resolve(ReflectionProvider $reflectionProvider, ?string $configured): string
    {
        if ($configured !== null && !$reflectionProvider->hasClass($configured)) {
            throw new InvalidArgumentException(sprintf("resourceDataBaseClass '%s' names no class. A base that does not exist switches the rule off, so it is refused rather than skipped.", $configured));
        }

        return $configured ?? self::DEFAULT;
    }
}
