<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Testing\PHPStanTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ResourceDataValidatorCollector;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceFormRequestToDtoRule;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidRelationLoadInResourceDataRule;

final class UnresolvedBaseClassConfigTest extends PHPStanTestCase
{
    public function testAnAbsentResourceDataBaseFromNeonStopsTheCollectorsResolution(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Absent\\NonExistentResourceDataBase' names no class.");

        self::getContainer()->getByType(ResourceDataValidatorCollector::class);
    }

    public function testAnAbsentResourceDataBaseFromNeonStopsTheRelationLoadRulesResolution(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Absent\\NonExistentResourceDataBase' names no class.");

        self::getContainer()->getByType(ForbidRelationLoadInResourceDataRule::class);
    }

    public function testAnAbsentFormRequestBaseFromNeonStopsRuleResolution(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("formRequestBaseClass 'App\\Absent\\NonExistentFormRequestBase' names no class.");

        self::getContainer()->getByType(EnforceFormRequestToDtoRule::class);
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/../Fixtures/UnresolvedConfig/absent-base-classes.neon',
        ];
    }
}
