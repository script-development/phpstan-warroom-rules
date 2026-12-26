<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use const PREG_SET_ORDER;

use FilesystemIterator;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\TrinaryLogic;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassConstantUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use SplFileInfo;

use function file_get_contents;
use function is_dir;
use function preg_match_all;
use function str_ends_with;

/**
 * Marks the members that a Blade template names. PHPStan does not read
 * templates, and view data often passes through an array that has lost its
 * types, so the name decides: `$customer->address` marks every `$address`, and
 * `Contact::PHONE` that of every class `Contact`.
 */
final class BladeTemplateUsageProvider implements MemberUsageProvider
{
    /** @var array<string, true>|null `->name`, `->name()`, `Class::name` and `Class::name()` */
    private ?array $named = null;

    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private string $viewsDirectory,
    ) {}

    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof ClassLike || $node->namespacedName === null) {
            return [];
        }

        $named = $this->named();
        $name = $node->namespacedName->toString();
        $class = $this->reflectionProvider->getClass($name)->getNativeReflection();
        $origin = UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Named in a Blade template'));
        $short = $class->getShortName();
        $usages = [];

        foreach ($class->getMethods() as $method) {
            if (isset($named["->{$method->getName()}()"]) || isset($named["{$short}::{$method->getName()}()"])) {
                $usages[] = new ClassMethodUsage($origin, new ClassMethodRef($name, $method->getName(), possibleDescendant: false));
            }
        }

        foreach ($class->getProperties() as $property) {
            if (isset($named["->{$property->getName()}"])) {
                $usages[] = new ClassPropertyUsage($origin, new ClassPropertyRef($name, $property->getName(), possibleDescendant: false), AccessType::READ);
            }
        }

        foreach ($class->getReflectionConstants() as $constant) {
            if (isset($named["{$short}::{$constant->getName()}"])) {
                $usages[] = new ClassConstantUsage($origin, new ClassConstantRef($name, $constant->getName(), possibleDescendant: false, isEnumCase: TrinaryLogic::createMaybe()));
            }
        }

        return $usages;
    }

    /**
     * @return array<string, true>
     */
    private function named(): array
    {
        if ($this->named !== null) {
            return $this->named;
        }

        $this->named = [];

        if (!is_dir($this->viewsDirectory)) {
            return $this->named;
        }

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->viewsDirectory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $template = file_get_contents($file->getPathname());

            if ($template === false) {
                throw new RuntimeException("Blade template {$file->getPathname()} can't be read, so what it uses would look dead.");
            }

            preg_match_all('/(->|\b[A-Z]\w*::)(\w+)(?:\s*(\())?/', $template, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $this->named[$match[1] . $match[2] . (isset($match[3]) ? '()' : '')] = true;
            }
        }

        return $this->named;
    }
}
