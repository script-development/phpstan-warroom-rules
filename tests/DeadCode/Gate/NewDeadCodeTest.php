<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\DeadCode\Gate;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ScriptDevelopment\PhpstanWarroomRules\DeadCode\Gate\Broken;
use ScriptDevelopment\PhpstanWarroomRules\DeadCode\Gate\NewDeadCode;

use function dirname;

final class NewDeadCodeTest extends TestCase
{
    private const string OLD = <<<'PHP'
        <?php
        namespace App;
        final class Old
        {
            use Walks;
            public const string LIMIT = 'x', OTHER = 'y';
            private int $count = 1, $size = 2;
            public function __construct(int $plain, private string $promoted, private int $second) {}
            public function run(): void {}
        }
        enum Kind { case One; }
        PHP;

    private string $repository;

    private string $before;

    protected function setUp(): void
    {
        $this->before = (string) getcwd();
        $this->repository = (string) realpath(sys_get_temp_dir()) . '/new-dead-code-test-' . bin2hex(random_bytes(6));
        mkdir($this->repository);
        chdir($this->repository);
        exec('git init -q . && git config user.name t && git config user.email t@example.com');
        $this->write('app/Old.php', self::OLD);
        $this->write('app/Untouched.php', '<?php namespace App; final class Untouched { public function idle(): void {} }');
        $this->write('notes.txt', 'plain');
        $this->commit();
    }

    protected function tearDown(): void
    {
        chdir($this->before);
        exec('rm -rf ' . escapeshellarg($this->repository));
    }

    public function testOnlyMembersThatDidNotExistAreNew(): void
    {
        $this->write('app/Old.php', self::OLD . "\n// touched");
        $this->write('app/Fresh.php', '<?php namespace App; final class Fresh {}');
        $this->write('notes.txt', 'changed');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Old.php' => [
                'Unused App\Old::LIMIT', 'Unused App\Old::OTHER', 'Unused App\Old::run',
                'Property App\Old::$count is never read', 'Property App\Old::$size is never read',
                'Property App\Old::$promoted is never read', 'Property App\Old::$second is never read', 'Unused App\Kind::One',
                'Unused App\Old::plain', 'Unused App\Old::added',
            ],
            'app/Fresh.php' => ['Unused App\Fresh::run'],
            'app/Untouched.php' => ['Unused App\Untouched::idle', 'Unused App\Untouched::other'],
        ]));

        self::assertSame([
            ['file' => 'app/Old.php', 'line' => 9, 'message' => 'Unused App\Old::plain'],
            ['file' => 'app/Old.php', 'line' => 10, 'message' => 'Unused App\Old::added'],
            ['file' => 'app/Fresh.php', 'line' => 1, 'message' => 'Unused App\Fresh::run'],
        ], $added);
    }

    public function testAMemberIsNewBesideAnOldOneOfAnotherKind(): void
    {
        $this->write('app/Counter.php', '<?php namespace App; class Counter { const Total = 1; public int $size = 1; public int $Limit = 1; public function count(): int { return 1; } }');
        $this->commit();
        $this->write('app/Counter.php', '<?php namespace App; class Counter { const Total = 1; const Limit = 1; public int $size = 1; public int $Limit = 1; public int $count = 1; public int $Total = 1; public function count(): int { return 1; } public function size(): int { return 1; } }');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report(['app/Counter.php' => [
            'Unused App\Counter::Total', 'Property App\Counter::$size is never read', 'Unused App\Counter::count',
            'Property App\Counter::$count is never read', 'Property App\Counter::$Total is never read', 'Unused App\Counter::size', 'Unused App\Counter::Limit',
        ]]));

        self::assertSame([
            'Property App\Counter::$count is never read', 'Property App\Counter::$Total is never read', 'Unused App\Counter::size', 'Unused App\Counter::Limit',
        ], array_column($added, 'message'));
    }

    public function testAMovedFileAndARenamedClassKeepTheirOldMembers(): void
    {
        $this->write('app/Deep/Older.php', str_replace(['namespace App;', 'class Old'], ['namespace App\Deep;', 'class Older'], self::OLD));
        unlink('app/Old.php');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Deep/Older.php' => ['Unused App\Deep\Older::run', 'Unused App\Deep\Older::added'],
        ]));

        self::assertSame(['Unused App\Deep\Older::added'], array_column($added, 'message'));
    }

    public function testAMemberThatMovedToANewFileKeepsPassingOnlyUnderItsClass(): void
    {
        unlink('app/Old.php');
        $this->write('app/Two.php', '<?php namespace App\Two; final class Old { public function run(): void {} } final class Two { public function run(): void {} }');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Two.php' => ['Unused App\Two\Old::run', 'Unused App\Two\Two::run'],
        ]));

        self::assertSame(['Unused App\Two\Two::run'], array_column($added, 'message'));
    }

    public function testAClassThatStaysHidesNothingOfAnother(): void
    {
        $this->write('app/Old.php', self::OLD . "\nfinal class Second { public function run(): void {} }");
        $this->write('app/Other/Old.php', '<?php namespace App\Other; final class Old { public function run(): void {} }');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Old.php' => ['Unused App\Old::run', 'Unused App\Second::run'],
            'app/Other/Old.php' => ['Unused App\Other\Old::run'],
        ]));

        self::assertSame(['Unused App\Second::run', 'Unused App\Other\Old::run'], array_column($added, 'message'));
    }

    public function testAClassRenamedInItsFileKeepsItsOldMembers(): void
    {
        $this->write('app/Old.php', str_replace('class Old', 'class Older', self::OLD));
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Old.php' => ['Unused App\Older::run', 'Unused App\Older::added'],
        ]));

        self::assertSame(['Unused App\Older::added'], array_column($added, 'message'));
    }

    public function testAnotherClassInThePlaceOfOneThatIsGoneIsNew(): void
    {
        $this->write('app/Gone.php', '<?php namespace App; final class Gone { public function run(): int { return 1; } }');
        $this->commit();
        unlink('app/Gone.php');
        $this->write('app/Old.php', '<?php namespace App; final class Fresh { public function run(): int { return 2; } }');
        $this->write('app/Other/Gone.php', '<?php namespace App\Other; interface Kept {} final class Gone { private const A = 1; public function run(): int { return 3; } }');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Old.php' => ['Unused App\Fresh::run'],
            'app/Other/Gone.php' => ['Unused App\Other\Gone::run'],
        ]));

        self::assertSame(['Unused App\Fresh::run', 'Unused App\Other\Gone::run'], array_column($added, 'message'));
    }

    public function testARenamedClassKeepsAMemberThatNamesIt(): void
    {
        $old = <<<'PHP'
            <?php
            namespace App;
            // één
            final class Name
            {
                public const string LIMIT = 'x';
                private int $count = 1;
                private int $size = 2;
                public function run(): void { $this->count = $this->size; }
                public static function make(): Name { return new Name; }
            }
            PHP;
        $this->write('app/Name.php', $old);
        $this->commit();
        unlink('app/Name.php');
        $this->write('app/Title.php', str_replace(['Name', 'één'], ['Title', 'een'], $old));
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report(['app/Title.php' => ['Unused App\Title::make']]));

        self::assertSame([], $added);
    }

    public function testAMovedClassKeepsAMemberThatChangedOnTheWay(): void
    {
        unlink('app/Old.php');
        $this->write('app/Deep/Old.php', str_replace(['namespace App;', 'run(): void {}'], ['namespace App\Deep;', 'run(): void { return; }'], self::OLD));
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report(['app/Deep/Old.php' => ['Unused App\Deep\Old::run']]));

        self::assertSame([], $added);
    }

    public function testTheBaseIsWhereTheBranchLeftIt(): void
    {
        exec('git checkout -q -b topic && git checkout -q -');
        $this->write('app/Elsewhere.php', '<?php namespace App; final class Elsewhere {}');
        $this->commit();
        exec('git branch -f base && git checkout -q topic');
        $this->write('app/Fresh.php', '<?php namespace App; final class Fresh {}');
        $this->commit();

        $added = NewDeadCode::since('base')->in($this->report([
            'app/Elsewhere.php' => ['Unused App\Elsewhere::run'],
            'app/Fresh.php' => ['Unused App\Fresh::run'],
        ]));

        self::assertSame(['app/Fresh.php'], array_column($added, 'file'));
    }

    public function testAnInterfaceIsLeftOutButItsConstantsAndATraitIsReadBehindItsUser(): void
    {
        $this->write('app/Shapes.php', '<?php namespace App; interface Shape {} final class Square {} trait Sides {}');
        $this->commit();

        $added = NewDeadCode::since('HEAD^1')->in($this->report([
            'app/Shapes.php' => ['Unused App\Shape::area', 'Unused App\Square::area', 'Property App\Shape::$name is never read', 'Unused App\Shape::Corners'],
            'app/Shapes.php (in context of class App\Square)' => ['Unused App\Sides::count'],
        ]));

        self::assertSame([
            ['file' => 'app/Shapes.php', 'line' => 2, 'message' => 'Unused App\Square::area'],
            ['file' => 'app/Shapes.php', 'line' => 4, 'message' => 'Unused App\Shape::Corners'],
            ['file' => 'app/Shapes.php', 'line' => 1, 'message' => 'Unused App\Sides::count'],
        ], $added);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function reportsWithoutAVerdict(): iterable
    {
        yield 'no JSON' => ['Out of memory', 'PHPStan gave no report: Out of memory'];
        yield 'no errors list' => ['{"files":{}}', 'PHPStan gave no report'];
        yield 'no files' => ['{"errors":[]}', 'PHPStan gave no report'];
        yield 'an internal error' => ['{"files":{},"errors":["Child process died"]}', 'PHPStan did not finish: Child process died'];
        yield 'no control class' => ['{"files":{},"errors":[]}', 'did not report the control class'];
        yield 'an error of another kind' => [
            '{"files":{"/a.php":{"messages":[{"message":"Syntax error","line":3,"identifier":"phpstan.parse"}]}},"errors":[]}',
            '/a.php:3 Syntax error',
        ];
        yield 'an error without an identifier' => ['{"files":{"/a.php":{"messages":[{"message":"Odd","line":1}]}},"errors":[]}', '/a.php:1 Odd'];
        yield 'a finding on no member' => [
            '{"files":{"/a.php":{"messages":[{"message":"Something else","line":1,"identifier":"shipmonk.deadMethod"}]}},"errors":[]}',
            'No class member in "Something else"',
        ];
    }

    #[DataProvider('reportsWithoutAVerdict')]
    public function testAReportWithoutAVerdictIsBroken(string $report, string $message): void
    {
        $gate = NewDeadCode::since('HEAD');

        $this->expectException(Broken::class);
        $this->expectExceptionMessage($message);

        $gate->in($report);
    }

    public function testABaseGitDoesNotKnowIsBroken(): void
    {
        $this->expectException(Broken::class);
        $this->expectExceptionMessage("git merge-base 'nosuchref' HEAD failed (exit 128): fatal: Not a valid object name nosuchref");

        NewDeadCode::since('nosuchref');
    }

    /**
     * @param array<string, list<string>> $findings by path; the line is the finding's place in its list
     */
    private function report(array $findings): string
    {
        $files = ['/tmp/DeadCodeControl.php' => ['messages' => [
            ['message' => 'Unused DeadCodeGate\DeadCodeControl::neverCalled', 'line' => 7, 'identifier' => 'shipmonk.deadMethod'],
        ]]];

        foreach ($findings as $path => $messages) {
            foreach ($messages as $index => $message) {
                $identifier = match (true) {
                    str_contains($message, '$') => 'shipmonk.deadProperty.neverRead',
                    preg_match('/::[A-Z]/', $message) === 1 => 'shipmonk.deadConstant',
                    default => 'shipmonk.deadMethod',
                };
                $files["{$this->repository}/{$path}"]['messages'][] = ['message' => $message, 'line' => $index + 1, 'identifier' => $identifier];
            }
        }

        return json_encode(['files' => $files, 'errors' => []], JSON_THROW_ON_ERROR);
    }

    private function commit(): void
    {
        exec('git add -A && git commit -qm change 2>&1', $output, $status);
        self::assertSame(0, $status, implode("\n", $output));
    }

    private function write(string $file, string $content): void
    {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), recursive: true);
        }

        file_put_contents($file, $content);
    }
}
