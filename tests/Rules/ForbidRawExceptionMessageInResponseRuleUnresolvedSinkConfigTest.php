<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Testing\PHPStanTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidRawExceptionMessageInResponseRule;

final class ForbidRawExceptionMessageInResponseRuleUnresolvedSinkConfigTest extends PHPStanTestCase
{
    public function testASinkOnAnAbsentClassFromNeonStopsRuleResolution(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "rawExceptionMessageSinks entry 'App\\Absent\\InvoiceLog::recordError' names no class.",
        );

        self::getContainer()->getByType(ForbidRawExceptionMessageInResponseRule::class);
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/../Fixtures/RawExceptionMessageInResponse/absent-sink-class.neon',
        ];
    }
}
