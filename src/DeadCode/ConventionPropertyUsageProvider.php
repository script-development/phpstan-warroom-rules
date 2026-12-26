<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Mail\Mailable;
use OwenIt\Auditing\Contracts\Auditable;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

use function in_array;

/**
 * Marks the properties that a framework reads or sets by name from a class that
 * implements its contract, and the public ones that a mailable gives its view.
 */
final class ConventionPropertyUsageProvider implements MemberUsageProvider
{
    /** @var array<string, list<string>> contract => properties */
    private const array READ_BY_NAME = [
        ShouldQueue::class => ['afterCommit', 'backoff', 'connection', 'deleteWhenMissingModels', 'failOnTimeout', 'maxExceptions', 'queue', 'timeout', 'tries', 'uniqueFor'],
        Mailable::class => ['afterCommit', 'backoff', 'maxExceptions', 'timeout', 'tries'],
        ValidationRule::class => ['implicit'],
        Auditable::class => ['auditDriver', 'auditEvents', 'auditExclude', 'auditInclude', 'auditStrict', 'auditThreshold', 'auditTimestamps'],
    ];

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof Class_ || $node->namespacedName === null) {
            return [];
        }

        $class = $this->reflectionProvider->getClass($node->namespacedName->toString());
        $names = $this->readByName($class);
        $isMailable = $class->is(Mailable::class);
        $usages = [];

        foreach ($class->getNativeReflection()->getProperties() as $property) {
            $isConvention = in_array($property->getName(), $names, true);

            foreach (AccessType::cases() as $access) {
                if ($isConvention || ($isMailable && $property->isPublic() && $access === AccessType::READ)) {
                    $usages[] = new ClassPropertyUsage(
                        UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Used by the framework')),
                        new ClassPropertyRef($class->getName(), $property->getName(), possibleDescendant: false),
                        $access,
                    );
                }
            }
        }

        return $usages;
    }

    /**
     * @return list<string>
     */
    private function readByName(ClassReflection $class): array
    {
        // PHP itself sets a stream wrapper's context.
        $names = $class->hasNativeMethod('stream_open') ? ['context'] : [];

        foreach (self::READ_BY_NAME as $contract => $properties) {
            if ($class->is($contract)) {
                $names = [...$names, ...$properties];
            }
        }

        return $names;
    }
}
