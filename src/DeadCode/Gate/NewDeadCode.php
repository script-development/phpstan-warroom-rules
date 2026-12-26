<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode\Gate;

use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

use function array_key_exists;
use function array_map;
use function array_slice;
use function count;
use function escapeshellarg;
use function exec;
use function explode;
use function file_get_contents;
use function implode;
use function is_array;
use function is_string;
use function json_decode;
use function mb_strlen;
use function mb_substr;
use function preg_match;
use function str_ends_with;
use function str_starts_with;

/**
 * The findings of the dead-code detector that a change adds: those on a class
 * member that did not exist at the base. One run at the head is enough, since
 * the base is only parsed. A member that was there keeps passing when its file
 * or its class moves, and when the change removes its last caller.
 */
final class NewDeadCode
{
    /** Analysed with the app. Without a finding on it the detector did not run, and a report without findings says nothing. */
    public const string CONTROL_SOURCE = <<<'PHP'
        <?php

        namespace DeadCodeGate;

        final class DeadCodeControl
        {
            public static function neverCalled(): void {}
        }

        PHP;

    private const string CONTROL = 'DeadCodeGate\DeadCodeControl::neverCalled';

    /**
     * @param array<string, string|null> $changed changed file => the file it was at the base
     * @param array<string, true>        $members `Class::member`, by short class name, in every changed file as it was
     * @param array<string, true>        $inFile  `file::member`, by the file's name at the base
     */
    private function __construct(
        private string $root,
        private array $changed,
        private array $members,
        private array $inFile,
    ) {}

    public static function since(string $base): self
    {
        $root = self::git('rev-parse --show-toplevel')[0] ?? throw new Broken('This is no git checkout.');
        $from = self::git('merge-base ' . escapeshellarg($base) . ' HEAD')[0] ?? throw new Broken("No common commit with {$base}.");
        $changed = $members = $inFile = [];

        foreach (self::git('-c core.quotePath=false diff --name-status --find-renames ' . $from . ' HEAD') as $line) {
            $fields = explode("\t", $line);
            $old = str_starts_with($fields[0], 'A') ? null : $fields[1];

            if (!str_starts_with($fields[0], 'D')) {
                $changed[$fields[count($fields) - 1]] = $old;
            }

            if ($old === null || !str_ends_with($old, '.php')) {
                continue;
            }

            foreach (self::membersOf(implode("\n", self::git('show ' . escapeshellarg("{$from}:{$old}")))) as [$class, $member]) {
                $members["{$class}::{$member}"] = true;
                $inFile["{$old}::{$member}"] = true;
            }
        }

        return new self($root, $changed, $members, $inFile);
    }

    /**
     * @return list<array{file: string, line: int, message: string}>
     */
    public function in(string $report): array
    {
        $decoded = json_decode($report, true);

        if (!is_array($decoded) || !is_array($decoded['files'] ?? null) || !is_array($decoded['errors'] ?? null)) {
            throw new Broken('PHPStan gave no report: ' . mb_substr($report, 0, 2_000));
        }

        /** @var array{files: array<string, array{messages: list<array{message: string, line: int|null, identifier?: string}>}>, errors: list<string>} $decoded */
        if ($decoded['errors'] !== []) {
            throw new Broken('PHPStan did not finish: ' . implode("\n", array_slice($decoded['errors'], 0, 5)));
        }

        $added = [];
        $controlled = false;

        foreach ($decoded['files'] as $path => $file) {
            foreach ($file['messages'] as $finding) {
                if (!str_starts_with($finding['identifier'] ?? '', 'shipmonk.')) {
                    throw new Broken("{$path}:{$finding['line']} {$finding['message']}");
                }

                if (preg_match('/((?:\w+\\\)*(\w+))::\$?(\w+)/', $finding['message'], $match) !== 1) {
                    throw new Broken("No class member in \"{$finding['message']}\"");
                }

                if ("{$match[1]}::{$match[3]}" === self::CONTROL) {
                    $controlled = true;

                    continue;
                }

                // PHPStan names the class behind the path of a trait.
                $relative = mb_substr(explode(' (in context of ', $path)[0], mb_strlen($this->root) + 1);

                if ($this->isNew($relative, $match[2], $match[3]) && !$this->isInterface($relative, $match[2])) {
                    $added[] = ['file' => $relative, 'line' => (int) $finding['line'], 'message' => $finding['message']];
                }
            }
        }

        if (!$controlled) {
            throw new Broken('the detector did not report the control class.');
        }

        return $added;
    }

    private function isNew(string $file, string $class, string $member): bool
    {
        if (!array_key_exists($file, $this->changed)) {
            return false;
        }

        return !isset($this->members["{$class}::{$member}"])
            && !isset($this->inFile["{$this->changed[$file]}::{$member}"]);
    }

    /**
     * Often only the classes behind an interface are called by type. Without any call, the detector reports theirs.
     */
    private function isInterface(string $file, string $class): bool
    {
        foreach (self::classesOf((string) file_get_contents("{$this->root}/{$file}")) as $declared) {
            if ($declared instanceof Interface_ && $declared->name?->toString() === $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<ClassLike>
     */
    private static function classesOf(string $source): array
    {
        return (new NodeFinder)->findInstanceOf((new ParserFactory)->createForHostVersion()->parse($source) ?? [], ClassLike::class);
    }

    /**
     * @return list<array{string, string}>
     */
    private static function membersOf(string $source): array
    {
        $members = [];

        foreach (self::classesOf($source) as $class) {
            $name = $class->name?->toString() ?? '';

            foreach ($class->stmts as $statement) {
                $names = match (true) {
                    $statement instanceof ClassMethod => [$statement->name, ...self::promoted($statement)],
                    $statement instanceof Property => array_map(static fn($property) => $property->name, $statement->props),
                    $statement instanceof ClassConst => array_map(static fn($constant) => $constant->name, $statement->consts),
                    $statement instanceof EnumCase => [$statement->name],
                    default => [],
                };

                foreach ($names as $member) {
                    $members[] = [$name, is_string($member) ? $member : $member->toString()];
                }
            }
        }

        return $members;
    }

    /**
     * @return list<string>
     */
    private static function promoted(ClassMethod $method): array
    {
        $names = [];

        foreach ($method->params as $parameter) {
            if ($parameter->isPromoted() && $parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $names[] = $parameter->var->name;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function git(string $arguments): array
    {
        exec("git {$arguments} 2>/dev/null", $output, $status);

        if ($status !== 0) {
            exec("git {$arguments} 2>&1", $said);

            throw new Broken("git {$arguments} failed (exit {$status}): " . implode("\n", $said));
        }

        return $output;
    }
}
