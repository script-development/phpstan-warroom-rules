<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\DeadCode\Gate;

use const PHP_BINARY;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function dirname;

final class DeadCodeGateTest extends TestCase
{
    private const string PACKAGE = __DIR__ . '/../../..';

    private const string OLD = <<<'PHP'
        <?php
        namespace App;
        final class Old
        {
            public static function used(): string { return self::kept(); }
            public static function kept(): string { return 'x'; }
            public static function alreadyDead(): int { return 1; }
        }
        PHP;

    private string $repository;

    protected function setUp(): void
    {
        $this->repository = sys_get_temp_dir() . '/dead-code-gate-test-' . bin2hex(random_bytes(6));
        mkdir($this->repository . '/app', recursive: true);
        $package = realpath(self::PACKAGE);

        $this->write('gate.neon', <<<"EOF"
            includes:
                - {$package}/vendor/shipmonk/dead-code-detector/rules.neon
                - {$package}/dead-code.neon
            parameters:
                paths: [app, main.php]
                tmpDir: .cache
            EOF);
        $this->write('.gitignore', '.cache');
        $this->write('main.php', '<?php echo App\Old::used();');
        $this->write('app/Old.php', self::OLD);
        $this->shell('git init -q . && git config user.name t && git config user.email t@example.com');
        $this->commit();
    }

    protected function tearDown(): void
    {
        $this->shell('rm -rf ' . escapeshellarg($this->repository));
    }

    public function testNewDeadMembersFailWithTheirPlaceAndTheWayOut(): void
    {
        $this->write('app/Fresh.php', <<<'PHP'
            <?php
            namespace App;
            enum Kind: string { case One = 'one'; case Two = 'two'; }
            final class Fresh
            {
                public const string UNUSED = 'x';
                public function __construct(public string $neverRead) {}
                public function uncalled(): string { return Kind::One->value; }
            }
            PHP);
        $this->write('main.php', '<?php echo App\Old::used(); new App\Fresh("a");');
        $this->commit();

        [$status, $output] = $this->gate();

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('app/Fresh.php:3  Unused App\Kind::Two', $output);
        self::assertStringContainsString('app/Fresh.php:6  Unused App\Fresh::UNUSED', $output);
        self::assertStringContainsString('app/Fresh.php:7  Property App\Fresh::$neverRead is never read', $output);
        self::assertStringContainsString('app/Fresh.php:8  Unused App\Fresh::uncalled', $output);
        self::assertStringContainsString('4 new and unused', $output);
        self::assertStringContainsString('@api <who uses it, and how>', $output);
    }

    public function testADeadMemberAddedToAnOldFileFails(): void
    {
        $this->write('app/Old.php', str_replace('final class Old', "final class Old\n", str_replace('alreadyDead(): int { return 1; }', "alreadyDead(): int { return 1; }\n    public static function added(): int { return 1; }", self::OLD)));
        $this->commit();

        [$status, $output] = $this->gate();

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('Unused App\Old::added', $output);
        self::assertStringNotContainsString('alreadyDead', $output);

        [$status, $output] = $this->gate(inActions: 'true');

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('::error file=app/Old.php,line=9,title=Dead code::Unused App\Old::added', $output);
    }

    /**
     * @return iterable<string, array{array<string, string|null>}>
     */
    public static function changesWithoutNewDeadCode(): iterable
    {
        yield 'a file and a namespace that moved' => [[
            'app/Old.php' => null,
            'app/Deep/Old.php' => str_replace('namespace App;', 'namespace App\Deep;', self::OLD),
            'main.php' => '<?php echo App\Deep\Old::used();',
        ]];
        yield 'a class that moved into a file git calls new' => [[
            'app/Old.php' => null,
            'app/Other.php' => self::OLD . "\n" . 'final class Other { public static function used(): string { return "' . str_repeat('long ', 200) . '"; } }',
            'main.php' => '<?php echo App\Old::used(), App\Other::used();',
        ]];
        yield 'a class that got another name' => [[
            'app/Old.php' => str_replace('class Old', 'class Older', self::OLD),
            'main.php' => '<?php echo App\Older::used();',
        ]];
        yield 'the last caller of an old member gone' => [[
            'app/Old.php' => str_replace('return self::kept();', 'return "y";', self::OLD),
        ]];
        yield 'an interface whose class is called by its own type' => [[
            'app/Point.php' => '<?php namespace App; interface Point { public function run(): int; }',
            'app/First.php' => '<?php namespace App; final class First implements Point { public function run(): int { return 1; } }',
            'main.php' => '<?php echo App\Old::used(), (new App\First)->run();',
        ]];
        yield 'an @api that says who uses it' => [[
            'app/Printer.php' => '<?php namespace App; final class Printer { /** @api The printer calls this over SOAP. */ public static function job(): int { return 1; } }',
        ]];
    }

    /**
     * @param array<string, string|null> $change
     */
    #[DataProvider('changesWithoutNewDeadCode')]
    public function testAChangeWithoutNewDeadCodePasses(array $change): void
    {
        foreach ($change as $file => $content) {
            $content === null ? unlink("{$this->repository}/{$file}") : $this->write($file, $content);
        }

        $this->commit();

        [$status, $output] = $this->gate();

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('No new dead code.', $output);
    }

    public function testACheckThatCannotWorkFailsAsBroken(): void
    {
        foreach ([
            'merge-base' => ['nosuchref', 'gate.neon'],
            'There is no nothere.neon' => ['HEAD^1', 'nothere.neon'],
            'Usage:' => ['HEAD^1', ''],
            'PHPStan gave no report' => ['HEAD', 'gate.neon --memory-limit=nonsense'],
        ] as $message => [$base, $config]) {
            [$status, $output] = $this->gate($base, $config);

            self::assertSame(2, $status, $output);
            self::assertStringContainsString('The dead-code check itself did not work', $output);
            self::assertStringContainsString($message, $output);
        }

        $this->write('app/Broken.php', '<?php final class {');
        $this->commit();

        self::assertSame(2, $this->gate()[0]);
    }

    public function testItWritesNothingThroughTheSharedTemporaryFolder(): void
    {
        $name = 'dead-code-gate-' . md5(realpath($this->repository) . '/gate.neon');
        $this->write("tmp/{$name}/kept", '');
        $this->write('tmp/theirs', 'theirs');
        symlink("{$this->repository}/tmp/theirs", "{$this->repository}/tmp/{$name}/gate.neon");
        $this->commit();

        [$status, $output] = $this->gate(environment: "TMPDIR={$this->repository}/tmp");

        self::assertSame(0, $status, $output);
        self::assertSame('theirs', file_get_contents("{$this->repository}/tmp/theirs"));
        self::assertFileExists("{$this->repository}/.git/{$name}/gate.neon");
    }

    public function testATemplateThatCannotBeReadFailsAsBroken(): void
    {
        $this->write('resources/views/page.blade.php', '{{ $address->street }}');
        $this->write('app/Address.php', '<?php namespace App; final class Address { public function __construct(public string $street) {} }');
        $this->write('main.php', '<?php echo App\Old::used(); new App\Address("a");');
        $this->commit();

        self::assertSame(0, $this->gate()[0]);

        $this->shell('rm -rf .cache resources/views/page.blade.php');
        symlink('gone', "{$this->repository}/resources/views/page.blade.php");

        [$status, $output] = $this->gate();

        self::assertSame(2, $status, $output);
        self::assertStringContainsString("page.blade.php can't be read", $output);
    }

    public function testAnInterfaceNobodyUsesFailsOnItsClassAndItsConstants(): void
    {
        $this->write('app/Point.php', '<?php namespace App; interface Point { const int USED = 1; const int UNUSED = 2; public string $name { get; } public function run(): int; }');
        $this->write('app/First.php', '<?php namespace App; final class First implements Point { public string $name = "a"; public function run(): int { return 1; } }');
        $this->write('main.php', '<?php echo App\Old::used(), (new App\First)->name, App\First::USED;');
        $this->commit();

        [$status, $output] = $this->gate();

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('Unused App\First::run', $output);
        self::assertStringContainsString('Unused App\Point::UNUSED', $output);
        self::assertStringContainsString('2 new and unused', $output);
    }

    public function testADetectorThatReportsNothingFailsAsBroken(): void
    {
        $this->write('off.neon', <<<'EOF'
            includes: [gate.neon]
            parameters:
                shipmonkDeadCode:
                    detect:
                        deadMethods: false
            EOF);
        $this->commit();

        [$status, $output] = $this->gate(config: 'off.neon');

        self::assertSame(2, $status, $output);
        self::assertStringContainsString('did not report the control class', $output);
    }

    /**
     * @return array{int, string}
     */
    private function gate(string $base = 'HEAD^1', string $config = 'gate.neon', string $inActions = '', string $environment = ''): array
    {
        return $this->shell("GITHUB_ACTIONS={$inActions} {$environment} " . PHP_BINARY . ' ' . escapeshellarg((string) realpath(self::PACKAGE . '/bin/dead-code-gate')) . " {$base} {$config}");
    }

    private function commit(): void
    {
        self::assertSame(0, $this->shell('git add -A && git commit -qm change --allow-empty')[0]);
    }

    private function write(string $file, string $content): void
    {
        $path = "{$this->repository}/{$file}";

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), recursive: true);
        }

        file_put_contents($path, $content);
    }

    /**
     * @return array{int, string}
     */
    private function shell(string $command): array
    {
        exec('cd ' . escapeshellarg($this->repository) . " && ({$command}) 2>&1", $output, $status);

        return [$status, implode("\n", $output)];
    }
}
