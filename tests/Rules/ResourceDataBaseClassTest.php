<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Support\ResourceDataBaseClass;

final class ResourceDataBaseClassTest extends PHPStanTestCase
{
    public function testUnsetTakesTheDefaultEvenOnATreeWithoutIt(): void
    {
        self::assertSame('App\Http\Resources\ResourceData', ResourceDataBaseClass::resolve($this->treeWithoutClasses(), null));
    }

    public function testTheDefaultNamedExplicitlyOnATreeWithoutItIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Http\\Resources\\ResourceData' names no class.");

        ResourceDataBaseClass::resolve($this->treeWithoutClasses(), 'App\Http\Resources\ResourceData');
    }

    public function testAClassThatExistsIsTakenAsNamed(): void
    {
        self::assertSame(self::class, ResourceDataBaseClass::resolve(self::createReflectionProvider(), self::class));
    }

    private function treeWithoutClasses(): ReflectionProvider
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);

        return $reflectionProvider;
    }
}
