<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Support;

use function strcasecmp;

/**
 * The one class-name test the rules share. PHP resolves class names
 * case-insensitively, so a name read off the source names a class whatever
 * its case: `use Illuminate\Support\Facades\cache;` imports the `Cache` facade.
 * PHP folds ASCII letters only, and so does `strcasecmp()`.
 */
final class ClassName
{
    public static function is(string $name, string $class): bool
    {
        return strcasecmp($name, $class) === 0;
    }

    /**
     * @param list<string> $classes
     */
    public static function isAny(string $name, array $classes): bool
    {
        foreach ($classes as $class) {
            if (self::is($name, $class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template T
     *
     * @param array<string, T> $map
     *
     * @return T|null
     */
    public static function find(string $name, array $map): mixed
    {
        foreach ($map as $class => $entry) {
            if (self::is($name, $class)) {
                return $entry;
            }
        }

        return null;
    }
}
