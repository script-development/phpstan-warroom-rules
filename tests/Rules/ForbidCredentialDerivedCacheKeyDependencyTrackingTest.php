<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Analyser\Analyser;
use PHPStan\Analyser\AnalyserResultFinalizer;
use PHPStan\Analyser\ResultCache\FileResultCacheValueExtension;
use PHPStan\Testing\PHPStanTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidCredentialDerivedCacheKeyRule;

/**
 * `ForbidCredentialDerivedCacheKeyResultCacheTest` proves the warm run through
 * the binary, where a mutation run cannot see the rule execute; this reads the
 * values the rule's reused errors are kept against in-process.
 */
final class ForbidCredentialDerivedCacheKeyDependencyTrackingTest extends PHPStanTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/CredentialDerivedCacheKey/';

    public function testEveryFileACastMapIsReadFromIsAValueTheRulesErrorsDependOn(): void
    {
        $files = array_map(
            static fn(string $fixture): string => (string) realpath(self::FIXTURES . $fixture . '.php'),
            ['ResultCacheReads', 'ResultCacheVault', 'ResultCacheVaultBase', 'ResultCacheChildVault', 'ResultCacheTraitVault', 'ResultCacheVaultCasts'],
        );
        $container = self::getContainer();

        $results = $container->getByType(AnalyserResultFinalizer::class)->finalize(
            $container->getByType(Analyser::class)->analyse($files),
            false,
            false,
        )->getCollectedDataRuleResults();

        $tracked = [];

        foreach ($results[ForbidCredentialDerivedCacheKeyRule::class . '#1']->getValueDependencies() as [$extension, $key]) {
            if ($extension === FileResultCacheValueExtension::class) {
                $tracked[] = basename($key);
            }
        }

        foreach (['ResultCacheVault.php', 'ResultCacheVaultBase.php', 'ResultCacheChildVault.php', 'ResultCacheVaultCasts.php'] as $source) {
            self::assertContains($source, $tracked);
        }
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
            self::FIXTURES . 'ResultCache.neon',
        ];
    }
}
