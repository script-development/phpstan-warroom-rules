<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Bin;

use const PHP_BINARY;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

use function dirname;
use function escapeshellarg;
use function exec;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function proc_close;
use function proc_open;
use function rmdir;
use function stream_get_contents;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * PWR-0016. `bin/mutation-scope.php` decides how much of the mutation gate a
 * pull request runs, so each of its branches is driven here against a
 * throwaway git repository laid out like this one: a base commit, one change
 * on top, and the script run from the repository's root against the base.
 */
final class MutationScopeTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../bin/mutation-scope.php';

    private const string PACKAGE = 'ScriptDevelopment\PhpstanWarroomRules\\';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('mutation-scope-', true);
        mkdir($this->dir, 0o777, true);
        $this->git('init', '-q', '-b', 'main');

        $this->write([
            'README.md' => "# package\n",
            'LICENSE' => "MIT\n",
            'extension.neon' => "services: []\n",
            'src/Rules/AlphaRule.php' => "<?php\n",
            'src/Type/BetaExtension.php' => "<?php\n",
            'src/Collectors/GammaCollector.php' => "<?php\n",
            'src/Support/Delta.php' => "<?php\n",
            'src/Rules/EpsilonRule.php' => "<?php\n",
            'tests/Rules/AlphaRuleTest.php' => $this->test(['Rules\AlphaRule', 'Collectors\GammaCollector', 'Support\Delta'], 'Alpha'),
            'tests/Type/BetaExtensionTest.php' => $this->test(['Type\BetaExtension'], 'Beta'),
            'tests/Rules/EpsilonRuleTest.php' => $this->test(['Rules\EpsilonRule'], 'AlphaWide'),
            'tests/Rules/OrphanTest.php' => $this->test([], 'Alpha'),
            'tests/Fixtures/Alpha/Controller.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n",
            'tests/Fixtures/Alpha/HttpStub.php' => "<?php\n\nnamespace Illuminate\\Http;\n",
            'tests/Fixtures/AlphaWide/Controller.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n",
            'tests/Fixtures/Beta/Connection.php' => "<?php\n\nnamespace App\\Database;\n",
            'tests/Fixtures/Lonely/Action.php' => "<?php\n\nnamespace App\\Actions;\n",
        ]);
        $this->commit('base');
        $this->git('tag', 'base');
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
     * The change is each path's new content, or null to delete it. STDERR is
     * compared whole: it is the CI log's only account of why a run was scoped.
     *
     * @return iterable<string, array{array<string, string|null>, list<string>, list<string>}> the change, then the
     *                                                                                         lines on STDOUT and
     *                                                                                         on STDERR
     */
    public static function changes(): iterable
    {
        yield 'a rule is scoped to its own file' => [
            ['src/Rules/AlphaRule.php' => "<?php\n// changed\n"],
            ['SCOPED src/Rules/AlphaRule.php'],
            ['scoped  M src/Rules/AlphaRule.php'],
        ];

        yield 'a type extension is scoped to its own file' => [
            ['src/Type/BetaExtension.php' => "<?php\n// changed\n"],
            ['SCOPED src/Type/BetaExtension.php'],
            ['scoped  M src/Type/BetaExtension.php'],
        ];

        yield 'a collector is scoped to its own file' => [
            ['src/Collectors/GammaCollector.php' => "<?php\n// changed\n"],
            ['SCOPED src/Collectors/GammaCollector.php'],
            ['scoped  M src/Collectors/GammaCollector.php'],
        ];

        yield 'a test is scoped to every package class it imports' => [
            ['tests/Rules/AlphaRuleTest.php' => self::changedTest()],
            ['SCOPED src/Collectors/GammaCollector.php', 'SCOPED src/Rules/AlphaRule.php', 'SCOPED src/Support/Delta.php'],
            ['scoped  M tests/Rules/AlphaRuleTest.php -> src/Rules/AlphaRule.php, src/Collectors/GammaCollector.php, src/Support/Delta.php'],
        ];

        yield 'a type test is scoped to the class it imports' => [
            ['tests/Type/BetaExtensionTest.php' => "<?php\n\nuse " . self::PACKAGE . "Type\\BetaExtension;\n// changed\n"],
            ['SCOPED src/Type/BetaExtension.php'],
            ['scoped  M tests/Type/BetaExtensionTest.php -> src/Type/BetaExtension.php'],
        ];

        yield 'a test importing no package class runs everything' => [
            ['tests/Rules/OrphanTest.php' => "<?php\n// changed\n"],
            ['FULL'],
            ['full    tests/Rules/OrphanTest.php (imports no package class, so it may exercise any of them)'],
        ];

        yield 'a fixture is scoped to the classes its tests import' => [
            ['tests/Fixtures/Alpha/Controller.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n// changed\n"],
            ['SCOPED src/Collectors/GammaCollector.php', 'SCOPED src/Rules/AlphaRule.php', 'SCOPED src/Support/Delta.php'],
            ['scoped  M tests/Fixtures/Alpha/Controller.php -> src/Rules/AlphaRule.php, src/Collectors/GammaCollector.php, src/Support/Delta.php'],
        ];

        yield 'a fixture directory is matched whole, not by its name\'s prefix' => [
            ['tests/Fixtures/AlphaWide/Controller.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n// changed\n"],
            ['SCOPED src/Rules/EpsilonRule.php'],
            ['scoped  M tests/Fixtures/AlphaWide/Controller.php -> src/Rules/EpsilonRule.php'],
        ];

        yield 'a fixture named by a type test is scoped to what that test imports' => [
            ['tests/Fixtures/Beta/Connection.php' => "<?php\n\nnamespace App\\Database;\n// changed\n"],
            ['SCOPED src/Type/BetaExtension.php'],
            ['scoped  M tests/Fixtures/Beta/Connection.php -> src/Type/BetaExtension.php'],
        ];

        yield 'a fixture outside App\ runs everything' => [
            ['tests/Fixtures/Alpha/HttpStub.php' => "<?php\n\nnamespace Illuminate\\Http;\n// changed\n"],
            ['FULL'],
            ["full    tests/Fixtures/Alpha/HttpStub.php (declares 'Illuminate\\Http', outside App\\ — a classmapped stub every test can load)"],
        ];

        yield 'a fixture no test names runs everything' => [
            ['tests/Fixtures/Lonely/Action.php' => "<?php\n\nnamespace App\\Actions;\n// changed\n"],
            ['FULL'],
            ['full    tests/Fixtures/Lonely/Action.php (no test names Fixtures/Lonely and imports a package class)'],
        ];

        yield 'documentation and inert paths run nothing' => [
            ['README.md' => "# package, changed\n", 'LICENSE' => "MIT, changed\n"],
            ['NONE'],
            ['inert   M LICENSE', 'inert   M README.md'],
        ];

        yield 'configuration runs everything' => [
            ['extension.neon' => "services: [changed]\n"],
            ['FULL'],
            ['full    extension.neon (configuration, dependency, support or workflow file)'],
        ];

        yield 'a deletion runs everything' => [
            ['src/Rules/AlphaRule.php' => null],
            ['FULL'],
            ['full    src/Rules/AlphaRule.php (deleted — its former reach cannot be read from HEAD)'],
        ];

        yield 'one unmappable path among scoped ones runs everything' => [
            ['src/Rules/AlphaRule.php' => "<?php\n// changed\n", 'extension.neon' => "services: [changed]\n"],
            ['FULL'],
            ['scoped  M src/Rules/AlphaRule.php', 'full    extension.neon (configuration, dependency, support or workflow file)'],
        ];
    }

    /**
     * @param array<string, string|null> $change
     * @param list<string>               $stdout
     * @param list<string>               $stderr
     */
    #[DataProvider('changes')]
    public function testMapsAChangeToTheSourcesItReaches(array $change, array $stdout, array $stderr): void
    {
        $this->write($change);
        $this->commit('change');

        [$exit, $out, $err] = $this->scope('base');

        self::assertSame(0, $exit, $err);
        self::assertSame(implode("\n", $stdout) . "\n", $out);
        self::assertSame(implode("\n", $stderr) . "\n", $err);
    }

    public function testRefusesAnEmptyDiff(): void
    {
        [$exit, $out, $err] = $this->scope('HEAD');

        self::assertSame(2, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString('No changed paths', $err);
    }

    public function testRefusesABaseGitCannotRead(): void
    {
        [$exit, $out, $err] = $this->scope('no-such-ref');

        self::assertSame(2, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString("git diff against 'no-such-ref' failed", $err);
    }

    public function testRefusesToRunWithoutABase(): void
    {
        [$exit, $out, $err] = $this->scope(null);

        self::assertSame(2, $exit);
        self::assertSame('', $out);
        self::assertStringContainsString('Usage:', $err);
    }

    private static function changedTest(): string
    {
        return "<?php\n\nuse " . self::PACKAGE . "Rules\\AlphaRule;\nuse " . self::PACKAGE . "Collectors\\GammaCollector;\nuse "
            . self::PACKAGE . "Support\\Delta;\n\n// Fixtures/Alpha, changed\n";
    }

    /**
     * @param list<string> $imports package classes, relative to the package namespace
     */
    private function test(array $imports, string $fixtureDirectory): string
    {
        $source = "<?php\n\n";

        foreach ($imports as $import) {
            $source .= 'use ' . self::PACKAGE . $import . ";\n";
        }

        return $source . "\n// Fixtures/{$fixtureDirectory}\n";
    }

    /**
     * @param array<string, string|null> $files
     */
    private function write(array $files): void
    {
        foreach ($files as $path => $content) {
            if ($content === null) {
                unlink($this->dir . '/' . $path);

                continue;
            }

            if (!is_dir(dirname($this->dir . '/' . $path))) {
                mkdir(dirname($this->dir . '/' . $path), 0o777, true);
            }

            file_put_contents($this->dir . '/' . $path, $content);
        }
    }

    private function commit(string $message): void
    {
        $this->git('add', '-A');
        $this->git('-c', 'user.name=test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-q', '-m', $message);
    }

    private function git(string ...$args): void
    {
        $command = 'git -C ' . escapeshellarg($this->dir) . ' -c core.hooksPath=/dev/null';

        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }

        exec($command . ' 2>&1', $output, $status);

        if ($status !== 0) {
            throw new RuntimeException("{$command} failed: " . implode("\n", $output));
        }
    }

    /**
     * @return array{int, string, string} the exit code, STDOUT and STDERR
     */
    private function scope(?string $base): array
    {
        $command = [PHP_BINARY, self::SCRIPT];

        if ($base !== null) {
            $command[] = $base;
        }

        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->dir);

        if ($process === false) {
            throw new RuntimeException('could not start ' . self::SCRIPT);
        }

        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);

        return [proc_close($process), $out, $err];
    }
}
