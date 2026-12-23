<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Analyser\FileAnalyser;
use PHPStan\Analyser\ResultCache\ClassResultCacheValueExtension;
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
        $tracked = $this->tracked(FileResultCacheValueExtension::class);

        foreach (['ResultCacheUser', 'ResultCachePropertyUser', 'ResultCacheChild', 'ResultCacheBase', 'ResultCacheTraitUser', 'ResultCacheHasCasts'] as $source) {
            self::assertContains((string) realpath(self::FIXTURES . $source . '.php'), $tracked, $source);
        }
    }

    public function testAConfiguredModelThatDoesNotExistIsAClassDependencyOfTheWriteSite(): void
    {
        self::assertContains('App\Models\CredentialCastBypass\ResultCacheMissing', $this->tracked(ClassResultCacheValueExtension::class));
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

    /**
     * @return list<string> the keys tracked through one result-cache value extension
     */
    private function tracked(string $extensionClass): array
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
            if ($extension === $extensionClass) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
