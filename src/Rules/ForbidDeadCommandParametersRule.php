<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ConsoleCommandCollector;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ConsoleCommandMethodCollector;

use function array_key_exists;
use function count;
use function implode;
use function mb_strtolower;
use function sprintf;
use function str_starts_with;

/**
 * Forbids a console command whose `getOptions()` or `getArguments()` is never
 * read. `Illuminate\Console\Command::__construct()` calls `specifyParameters()`,
 * the one reader of both, only when the command has no signature; a
 * `#[Signature]` attribute on the class is copied into `$signature` before that
 * check. So once a command has a signature, an override of either method (its
 * own, a trait's, or an app parent's) registers nothing, unless the class calls
 * `specifyParameters()` itself. The command still runs, and reading the missing
 * option throws only at run time.
 *
 * The call is found by following the constructor that runs: the class's own, a
 * trait's or a parent's, through `$this->`, `static::`, `self::` and `parent::`
 * calls, and the `configure()` and `configureDefaults()` hooks the framework's
 * constructors call. A class constructor shadows a trait's. A signature is a
 * `#[Signature]` attribute, a `$signature` default, or a `$this->signature`
 * the constructor assigns before `parent::__construct()`.
 * Framework code (`Illuminate\`, `Symfony\`) is taken as never calling it but
 * from `Command::__construct()`, as in Laravel 13.48.
 *
 * Declines, never reports, when the path passes through code this run did not
 * analyse: a parent class or trait from a vendor package other than the
 * framework, or one a partial run leaves out. A `specifyParameters()` call
 * under a condition counts as registration: the branch may well run, and a
 * false positive costs more than a missed dead option (ADR-0021). For the same
 * reason a `$this->signature` assignment is read only from the top-level
 * statements of the constructor that runs: one under a condition, or in a
 * parent constructor it calls, is missed, never guessed at. Abstract commands
 * are not reported.
 *
 * Doctrine source: war-room §Architectural Principles — Explicit over implicit
 * (#1).
 *
 * @implements Rule<CollectedDataNode>
 */
final class ForbidDeadCommandParametersRule implements Rule
{
    private const array PARAMETER_METHODS = ['getoptions', 'getarguments'];

    /** Called on the command from `Command::__construct()` and Symfony's, with a signature. */
    private const array HOOK_METHODS = ['configure', 'configuredefaults'];

    /** @var array<string, array{list<string>, list<string>, list<string>}> */
    private array $calls = [];

    /** @var array<string, true> */
    private array $assignsSignature = [];

    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $this->calls = [];
        $this->assignsSignature = [];

        foreach ($node->get(ConsoleCommandMethodCollector::class) as $rows) {
            foreach ($rows as [$class, $method, $onThis, $onSelf, $onParent, $assignsSignature]) {
                $this->calls[$this->key($class, $method)] = [$onThis, $onSelf, $onParent];

                if ($assignsSignature) {
                    $this->assignsSignature[$this->key($class, $method)] = true;
                }
            }
        }

        $errors = [];

        foreach ($node->get(ConsoleCommandCollector::class) as $file => $rows) {
            foreach ($rows as [$name, $line]) {
                $command = $this->reflectionProvider->getClass($name);
                $unread = $this->unreadMethods($command);

                if ($unread === [] || !$this->hasSignature($command)) {
                    continue;
                }

                $seen = [];

                if ($this->reaches($command, $command->getNativeMethod('__construct'), $seen) !== false) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(sprintf(
                    '%s has a signature, so Illuminate\Console\Command never calls specifyParameters() and %s never read. '
                    . 'Declare them in the signature, or call $this->specifyParameters() after parent::__construct().',
                    $name,
                    implode('() and ', $unread) . (count($unread) === 1 ? '() is' : '() are'),
                ))
                    ->identifier('forbidDeadCommandParameters.neverRegistered')
                    ->file($file)
                    ->line($line)
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function unreadMethods(ClassReflection $command): array
    {
        $unread = [];

        foreach (self::PARAMETER_METHODS as $method) {
            if (!$command->hasNativeMethod($method)) {
                continue;
            }

            $reflection = $command->getNativeMethod($method);

            if (!$this->isFramework($reflection->getDeclaringClass())) {
                $unread[] = $reflection->getName();
            }
        }

        return $unread;
    }

    private function hasSignature(ClassReflection $command): bool
    {
        foreach ($command->getAttributes() as $attribute) {
            if ($attribute->getName() === Signature::class) {
                return true;
            }
        }

        if (($command->getNativeReflection()->getDefaultProperties()['signature'] ?? null) !== null) {
            return true;
        }

        $constructor = $command->getNativeMethod('__construct');

        return array_key_exists($this->key($constructor->getDeclaringClass()->getName(), '__construct'), $this->assignsSignature);
    }

    /**
     * Whether calling the method on the command reaches `specifyParameters()`:
     * null when part of the way runs through code this run did not analyse.
     *
     * @param array<string, true> $seen
     */
    private function reaches(ClassReflection $command, ExtendedMethodReflection $method, array &$seen): ?bool
    {
        $owner = $method->getDeclaringClass();
        $name = mb_strtolower($method->getName());
        $key = $this->key($owner->getName(), $name);

        if (array_key_exists($key, $seen)) {
            return false;
        }

        $seen[$key] = true;

        if ($this->isFramework($owner)) {
            if ($name !== '__construct') {
                return $name === 'specifyparameters';
            }

            // Command's constructor runs the hooks; a framework command's passes on to its parent's.
            return $owner->getName() === Command::class
                ? $this->reachesAny($command, $owner, self::HOOK_METHODS, [], [], $seen)
                : $this->reachesAny($command, $owner, [], [], ['__construct'], $seen);
        }

        if (!array_key_exists($key, $this->calls)) {
            return null;
        }

        [$onThis, $onSelf, $onParent] = $this->calls[$key];

        return $this->reachesAny($command, $owner, $onThis, $onSelf, $onParent, $seen);
    }

    /**
     * A `$this` or `static::` call runs the command's method, unless the owner
     * declares a private one of that name: PHP binds the call to that; a
     * `self::` call runs the one the owner sees, even where the command
     * overrides it.
     *
     * @param list<string>        $onThis
     * @param list<string>        $onSelf
     * @param list<string>        $onParent
     * @param array<string, true> $seen
     */
    private function reachesAny(ClassReflection $command, ClassReflection $owner, array $onThis, array $onSelf, array $onParent, array &$seen): ?bool
    {
        $unknown = false;
        $parent = $owner->getParentClass();
        $targets = [];

        foreach ($onThis as $method) {
            $own = $owner->hasNativeMethod($method) ? $owner->getNativeMethod($method) : null;

            if ($own !== null && $own->isPrivate() && $own->getDeclaringClass()->getName() === $owner->getName()) {
                $targets[] = $own;
            } elseif ($command->hasNativeMethod($method)) {
                $targets[] = $command->getNativeMethod($method);
            }
        }

        foreach ($onSelf as $method) {
            if ($owner->hasNativeMethod($method)) {
                $targets[] = $owner->getNativeMethod($method);
            }
        }

        foreach ($onParent as $method) {
            if ($parent?->hasNativeMethod($method) === true) {
                $targets[] = $parent->getNativeMethod($method);
            }
        }

        foreach ($targets as $target) {
            $reached = $this->reaches($command, $target, $seen);

            if ($reached === true) {
                return true;
            }

            $unknown = $unknown || $reached === null;
        }

        return $unknown ? null : false;
    }

    private function isFramework(ClassReflection $class): bool
    {
        return str_starts_with($class->getName(), 'Illuminate\\') || str_starts_with($class->getName(), 'Symfony\\');
    }

    private function key(string $class, string $method): string
    {
        return mb_strtolower($class . '|' . $method);
    }
}
