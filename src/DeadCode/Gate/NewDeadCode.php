<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode\Gate;

use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

use function array_any;
use function array_diff_key;
use function array_fill_keys;
use function array_key_exists;
use function array_map;
use function array_slice;
use function basename;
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
use function preg_replace;
use function str_ends_with;
use function str_replace;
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
     * @param array<string, string|null>                                         $changed changed file => the file it was at the base
     * @param array<string, array{file: string, members: array<string, string>}> $before  the classes of every changed file as it was
     * @param array<string, array{file: string, members: array<string, string>}> $after   and as it is
     */
    private function __construct(
        private string $root,
        private array $changed,
        private array $before,
        private array $after,
    ) {}

    public static function since(string $base): self
    {
        $root = self::git('rev-parse --show-toplevel')[0] ?? throw new Broken('This is no git checkout.');
        $from = self::git('merge-base ' . escapeshellarg($base) . ' HEAD')[0] ?? throw new Broken("No common commit with {$base}.");
        $changed = $before = $after = [];

        foreach (self::git('-c core.quotePath=false diff --name-status --find-renames ' . $from . ' HEAD') as $line) {
            $fields = explode("\t", $line);
            $old = str_starts_with($fields[0], 'A') ? null : $fields[1];
            $new = str_starts_with($fields[0], 'D') ? null : $fields[count($fields) - 1];

            if ($new !== null) {
                $changed[$new] = $old;
                $after += self::membersIn('HEAD', $new);
            }

            if ($old !== null) {
                $before += self::membersIn($from, $old);
            }
        }

        return new self($root, $changed, $before, $after);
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
                $identifier = $finding['identifier'] ?? '';

                if (!str_starts_with($identifier, 'shipmonk.')) {
                    throw new Broken("{$path}:{$finding['line']} {$finding['message']}");
                }

                if (preg_match('/([\w\\\]+)::\$?(\w+)/', $finding['message'], $match) !== 1) {
                    throw new Broken("No class member in \"{$finding['message']}\"");
                }

                if ("{$match[1]}::{$match[2]}" === self::CONTROL) {
                    $controlled = true;

                    continue;
                }

                // PHPStan names the class behind the path of a trait.
                $relative = mb_substr(explode(' (in context of ', $path)[0], mb_strlen($this->root) + 1);

                $member = match (true) {
                    str_starts_with($identifier, 'shipmonk.deadMethod') => "{$match[2]}()",
                    str_starts_with($identifier, 'shipmonk.deadProperty') => "\${$match[2]}",
                    default => $match[2],
                };

                if ($this->isNew($relative, $match[1], $member) && ($member === $match[2] || !$this->isInterface($relative, $match[1]))) {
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

        if (isset($this->before[$class])) {
            return !isset($this->before[$class]['members'][$member]);
        }

        return !array_any(
            array_diff_key($this->before, $this->after),
            fn(array $was, string $name): bool => isset($was['members'][$member]) && $this->tookOver($file, $class, $member, $name),
        );
    }

    /**
     * A class that is gone lives on under its own name in its own file. With only one of the two, it can be another class: then the code decides.
     */
    private function tookOver(string $file, string $class, string $member, string $gone): bool
    {
        $sameFile = $this->before[$gone]['file'] === $this->changed[$file];
        $sameName = self::short($gone) === self::short($class);
        $renamed = preg_replace('/\b' . self::short($gone) . '\b/', self::short($class), $this->before[$gone]['members'][$member]);

        return ($sameFile && $sameName)
            || (($sameFile || $sameName) && $renamed === ($this->after[$class]['members'][$member] ?? null));
    }

    private static function short(string $class): string
    {
        return basename(str_replace('\\', '/', $class));
    }

    /**
     * Often a method or a property is used only through the classes behind an interface. Without any use, the detector reports theirs. A constant it reports on the interface alone.
     */
    private function isInterface(string $file, string $class): bool
    {
        foreach (self::classesOf((string) file_get_contents("{$this->root}/{$file}")) as $declared) {
            if ($declared instanceof Interface_ && $declared->namespacedName?->toString() === $class) {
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
        $parsed = (new ParserFactory)->createForHostVersion()->parse($source) ?? [];

        return (new NodeFinder)->findInstanceOf((new NodeTraverser(new NameResolver))->traverse($parsed), ClassLike::class);
    }

    /**
     * @return array<string, array{file: string, members: array<string, string>}> by class; a member is `method()`, `$property` or `CONSTANT`, with its code
     */
    private static function membersIn(string $commit, string $file): array
    {
        if (!str_ends_with($file, '.php')) {
            return [];
        }

        $classes = [];
        $source = implode("\n", self::git('show ' . escapeshellarg("{$commit}:{$file}")));

        foreach (self::classesOf($source) as $class) {
            $members = [];

            foreach ($class->stmts as $statement) {
                $names = match (true) {
                    $statement instanceof ClassMethod => ["{$statement->name->toString()}()" => $statement, ...self::promoted($statement)],
                    $statement instanceof Property => array_fill_keys(array_map(static fn($property) => "\${$property->name->toString()}", $statement->props), $statement),
                    $statement instanceof ClassConst => array_fill_keys(array_map(static fn($constant) => $constant->name->toString(), $statement->consts), $statement),
                    $statement instanceof EnumCase => [$statement->name->toString() => $statement],
                    default => [],
                };

                foreach ($names as $member => $node) {
                    $members[$member] = mb_substr($source, $node->getStartFilePos(), $node->getEndFilePos() - $node->getStartFilePos() + 1, '8bit');
                }
            }

            if ($class->namespacedName !== null) {
                $classes[$class->namespacedName->toString()] = ['file' => $file, 'members' => $members];
            }
        }

        return $classes;
    }

    /**
     * @return array<string, Param>
     */
    private static function promoted(ClassMethod $method): array
    {
        $names = [];

        foreach ($method->params as $parameter) {
            if ($parameter->isPromoted() && $parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $names["\${$parameter->var->name}"] = $parameter;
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
