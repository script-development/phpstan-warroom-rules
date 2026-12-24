<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use const PHP_BINARY;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function basename;
use function copy;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_array;
use function json_decode;
use function mkdir;
use function proc_close;
use function proc_open;
use function rmdir;
use function sprintf;
use function str_replace;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * As `ForbidCredentialCastBypassResultCacheTest`, under bleedingEdge, where
 * PHPStan reuses a collected-data rule's errors while its collected data is
 * unchanged.
 */
final class ForbidCredentialDerivedCacheKeyResultCacheTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/CredentialDerivedCacheKey/';

    private const string NAME_CAST = "'name' => 'string',";

    private const string BOX_WRITE = "\$box->label = 'renamed';";

    private const string IDENTIFIER = 'forbidCredentialDerivedCacheKey.keyFromEncryptedAttribute';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('cast-bypass-result-cache-', true);
        mkdir($this->dir . '/src', 0o777, true);

        foreach (glob(self::FIXTURES . 'ResultCache*.php') ?: [] as $fixture) {
            copy($fixture, $this->dir . '/src/' . basename($fixture));
        }

        file_put_contents($this->dir . '/phpstan.neon', sprintf(
            "includes:\n    - %s\n    - phar://phpstan.phar/conf/bleedingEdge.neon\nparameters:\n    level: 0\n    paths:\n        - src\n    tmpDir: tmp\n    parallel:\n        maximumNumberOfProcesses: 1\n",
            dirname(__DIR__, 2) . '/extension.neon',
        ));
    }

    protected function tearDown(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->dir);
    }

    /**
     * @return array<string, array{string, int}> the file declaring the cast, and the line keying the cache by it
     */
    public static function castDeclarations(): array
    {
        return [
            'casts() on the model' => ['ResultCacheVault.php', 20],
            'casts() on the parent' => ['ResultCacheVaultBase.php', 21],
            'casts() in a trait' => ['ResultCacheVaultCasts.php', 22],
        ];
    }

    #[DataProvider('castDeclarations')]
    public function testAnEncryptedCastAddedIsReportedAtAnUnchangedCacheKeyFromAWarmCache(string $declaringFile, int $line): void
    {
        self::assertSame([], $this->analyse());

        $this->addEncryptedCast($declaringFile);

        self::assertSame([$line . ' ' . self::IDENTIFIER], $this->analyse(expectWarmCache: true));
    }

    #[DataProvider('castDeclarations')]
    public function testTheSameEditIsReportedFromAColdCache(string $declaringFile, int $line): void
    {
        $this->addEncryptedCast($declaringFile);

        self::assertSame([$line . ' ' . self::IDENTIFIER], $this->analyse());
    }

    public function testAPropertyWriteRemovedOrAddedInAnotherFileIsSeenFromAWarmCache(): void
    {
        $this->addEncryptedCast('ResultCacheVault.php');
        $writer = $this->dir . '/src/ResultCacheBoxLabel.php';
        $source = (string) file_get_contents($writer);

        self::assertSame(['20 ' . self::IDENTIFIER], $this->analyse());

        file_put_contents($writer, str_replace(self::BOX_WRITE, '', $source));

        self::assertSame(['27 ' . self::IDENTIFIER, '20 ' . self::IDENTIFIER], $this->analyse(expectWarmCache: true));

        file_put_contents($writer, $source);

        self::assertSame(['20 ' . self::IDENTIFIER], $this->analyse(expectWarmCache: true));
    }

    private function addEncryptedCast(string $declaringFile): void
    {
        $model = $this->dir . '/src/' . $declaringFile;
        $source = (string) file_get_contents($model);
        $edited = str_replace(self::NAME_CAST, self::NAME_CAST . "\n            'api_key' => 'encrypted',", $source);

        self::assertNotSame($source, $edited);
        file_put_contents($model, $edited);
    }

    /**
     * @return list<string> each reported error as its line and identifier
     */
    private function analyse(bool $expectWarmCache = false): array
    {
        $process = proc_open(
            [
                PHP_BINARY,
                dirname(__DIR__, 2) . '/vendor/bin/phpstan',
                'analyse',
                '--configuration=phpstan.neon',
                '--error-format=json',
                '--no-progress',
                '--memory-limit=1G',
                '-vv',
            ],
            [1 => ['file', $this->dir . '/stdout', 'w'], 2 => ['file', $this->dir . '/stderr', 'w']],
            $pipes,
            $this->dir,
        );
        self::assertNotFalse($process);
        proc_close($process);

        $stderr = (string) file_get_contents($this->dir . '/stderr');

        if ($expectWarmCache) {
            self::assertStringContainsString('Result cache restored', $stderr);
        }

        $stdout = (string) file_get_contents($this->dir . '/stdout');
        $report = json_decode($stdout, true);
        self::assertIsArray($report, $stdout . $stderr);
        self::assertSame([], $report['errors'], $stderr);

        $reported = [];

        foreach (is_array($report['files']) ? $report['files'] : [] as $file) {
            foreach ($file['messages'] as $message) {
                $reported[] = $message['line'] . ' ' . $message['identifier'];
            }
        }

        return $reported;
    }
}
