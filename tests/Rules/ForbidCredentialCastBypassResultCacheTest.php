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
 * A `RuleTestCase` analyses without PHPStan's result cache, so this test runs
 * the `phpstan` binary on a copy of the fixtures with a `tmpDir` of its own:
 * a cast declaration is edited between two runs and the write site is not.
 */
final class ForbidCredentialCastBypassResultCacheTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/CredentialCastBypass/';

    private const string NAME_CAST = "'name' => 'string',";

    private const string IDENTIFIER = 'forbidCredentialCastBypass.castBypassedByBuilderWrite';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('cast-bypass-result-cache-', true);
        mkdir($this->dir . '/src', 0o777, true);

        foreach (glob(self::FIXTURES . 'ResultCache*.php') ?: [] as $fixture) {
            copy($fixture, $this->dir . '/src/' . basename($fixture));
        }

        file_put_contents($this->dir . '/phpstan.neon', sprintf(
            "includes:\n    - %s\nparameters:\n    level: 0\n    paths:\n        - src\n    tmpDir: tmp\n    parallel:\n        maximumNumberOfProcesses: 1\n",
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
     * @return array<string, array{string, int}> the file declaring the cast, and the line writing to its model
     */
    public static function castDeclarations(): array
    {
        return [
            'casts() on the model' => ['ResultCacheUser.php', 17],
            '$casts on the model' => ['ResultCachePropertyUser.php', 18],
            'casts() on the parent' => ['ResultCacheBase.php', 19],
            '$casts in a trait' => ['ResultCacheHasCasts.php', 20],
        ];
    }

    #[DataProvider('castDeclarations')]
    public function testACredentialCastAddedIsReportedAtAnUnchangedWriteSiteFromAWarmCache(string $declaringFile, int $line): void
    {
        self::assertSame([], $this->analyse());

        $this->addPasswordCast($declaringFile);

        self::assertSame([$line . ' ' . self::IDENTIFIER], $this->analyse(expectWarmCache: true));
    }

    #[DataProvider('castDeclarations')]
    public function testTheSameEditIsReportedFromAColdCache(string $declaringFile, int $line): void
    {
        $this->addPasswordCast($declaringFile);

        self::assertSame([$line . ' ' . self::IDENTIFIER], $this->analyse());
    }

    private function addPasswordCast(string $declaringFile): void
    {
        $model = $this->dir . '/src/' . $declaringFile;
        $source = (string) file_get_contents($model);
        $edited = str_replace(self::NAME_CAST, self::NAME_CAST . "\n            'password' => 'hashed',", $source);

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
