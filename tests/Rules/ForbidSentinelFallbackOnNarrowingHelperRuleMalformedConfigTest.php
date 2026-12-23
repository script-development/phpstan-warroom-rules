<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Testing\PHPStanTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidSentinelFallbackOnNarrowingHelperRule;

final class ForbidSentinelFallbackOnNarrowingHelperRuleMalformedConfigTest extends PHPStanTestCase
{
    public function testAMalformedNullMeansAbsentEntryFromNeonStopsRuleResolution(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "narrowingHelperNullMeansAbsent entry 'App\\Support\\LeafReader:text' is not a `FQCN::method` signature",
        );

        self::getContainer()->getByType(ForbidSentinelFallbackOnNarrowingHelperRule::class);
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/malformed-null-means-absent.neon',
        ];
    }
}
