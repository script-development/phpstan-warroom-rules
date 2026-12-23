<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Analyser\FileAnalyser;
use PHPStan\Analyser\ResultCache\FileResultCacheValueExtension;
use PHPStan\Collectors\Registry as CollectorRegistry;
use PHPStan\Rules\Registry as RuleRegistry;
use PHPStan\Testing\PHPStanTestCase;

/**
 * `ForbidCredentialCastBypassResultCacheTest` proves the warm run through the
 * binary, where a mutation run cannot see the rule execute; this reads the
 * dependencies the write site hands the result cache in-process.
 */
final class ForbidCredentialCastBypassDependencyTrackingTest extends PHPStanTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/CredentialCastBypass/';

    public function testEveryFileACastMapIsReadFromIsAFileDependencyOfTheWriteSite(): void
    {
        $tracked = $this->trackedFiles();

        foreach (['ResultCacheUser', 'ResultCachePropertyUser', 'ResultCacheChild', 'ResultCacheBase', 'ResultCacheTraitUser', 'ResultCacheHasCasts'] as $source) {
            self::assertContains((string) realpath(self::FIXTURES . $source . '.php'), $tracked, $source);
        }
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
        ];
    }

    /**
     * @return list<string> the files the write site's analysis depends on by contents
     */
    private function trackedFiles(): array
    {
        $file = (string) realpath(self::FIXTURES . 'ResultCacheWrites.php');
        $container = self::getContainer();

        $result = $container->getByType(FileAnalyser::class)->analyseFile(
            $file,
            [$file => true],
            $container->getByType(RuleRegistry::class),
            $container->getByType(CollectorRegistry::class),
            null,
        );

        $keys = [];

        foreach ($result->getValueDependencies()['values'] as [$extension, $key]) {
            if ($extension === FileResultCacheValueExtension::class) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
