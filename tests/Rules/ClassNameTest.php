<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\TestCase;
use ScriptDevelopment\PhpstanWarroomRules\Support\ClassName;

use function file_get_contents;
use function glob;
use function implode;
use function preg_match;
use function preg_match_all;

final class ClassNameTest extends TestCase
{
    public function testIsMatchesTheClassInAnyCase(): void
    {
        self::assertTrue(ClassName::is(Cache::class, Cache::class));
        self::assertTrue(ClassName::is('illuminate\support\facades\cache', Cache::class));
        self::assertTrue(ClassName::is('Illuminate\Support\Facades\CACHE', Cache::class));
        self::assertFalse(ClassName::is('Illuminate\Support\Facades\Cached', Cache::class));
        self::assertFalse(ClassName::is('App\Cache', Cache::class));
        self::assertFalse(ClassName::is('App\Ärger', 'App\ärger'));
    }

    public function testIsAnyMatchesAnyListedClassInAnyCase(): void
    {
        self::assertTrue(ClassName::isAny('app\b', ['App\A', 'App\B']));
        self::assertFalse(ClassName::isAny('App\C', ['App\A', 'App\B']));
        self::assertFalse(ClassName::isAny('App\A', []));
    }

    public function testFindReturnsTheEntryOfTheClassInAnyCase(): void
    {
        $map = ['App\A' => ['first'], 'App\B' => ['second']];

        self::assertSame(['second'], ClassName::find('APP\b', $map));
        self::assertNull(ClassName::find('App\C', $map));
    }

    /**
     * The shape the helper replaces: a class name read off the source compared
     * as written, so `use Illuminate\Support\Facades\cache;` does not name the
     * `Cache` facade.
     */
    public function testNoSourceFileComparesAClassNameAsWritten(): void
    {
        $pattern = '/(?:resolveName\([^()]*\)|(?:->(?:class|type)|\$class)->toString\(\))\s*[!=]==|match \(\$scope->resolveName\(/';

        self::assertSame(1, preg_match($pattern, '$scope->resolveName($node->class) !== self::JSON_RESPONSE_CLASS'), 'The pattern no longer matches the shape it forbids.');
        self::assertSame(1, preg_match($pattern, '$param->type->toString() === self::FORBIDDEN_CLASS'), 'The pattern no longer matches the shape it forbids.');
        self::assertSame(1, preg_match($pattern, 'return match ($scope->resolveName($node->class)) {'), 'The pattern no longer matches the shape it forbids.');
        self::assertSame(0, preg_match($pattern, 'ClassName::is($scope->resolveName($node->class), self::JSON_RESPONSE_CLASS)'), 'The pattern matches the folded form.');

        $files = [...glob(__DIR__ . '/../../src/Rules/*.php') ?: [], ...glob(__DIR__ . '/../../src/Collectors/*.php') ?: []];

        self::assertNotEmpty($files, 'No source files found, so the scan measures nothing.');

        $offenders = [];

        foreach ($files as $file) {
            $source = file_get_contents($file);

            self::assertNotFalse($source);

            if (preg_match_all($pattern, $source) > 0) {
                $offenders[] = $file;
            }
        }

        self::assertSame([], $offenders, 'Use ClassName::is() instead: ' . implode(', ', $offenders));
    }
}
