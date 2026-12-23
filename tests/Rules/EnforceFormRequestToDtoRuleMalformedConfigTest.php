<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Testing\PHPStanTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceFormRequestToDtoRule;

/**
 * The consumer path: a malformed name passes the parameter schema
 * (`listOf(string())`) and must still stop at rule resolution.
 */
final class EnforceFormRequestToDtoRuleMalformedConfigTest extends PHPStanTestCase
{
    public function testAMalformedNameFromNeonStopsRuleResolution(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("formRequestToDtoMethodNames entry 'toFilterDto()' is not a method name");

        self::getContainer()->getByType(EnforceFormRequestToDtoRule::class);
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/../Fixtures/FormRequestToDto/malformed-dto-method-name.neon',
        ];
    }
}
