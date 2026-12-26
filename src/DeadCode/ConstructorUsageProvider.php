<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Database\Seeder;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\ClassReflection;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

use function array_map;
use function array_values;
use function preg_match;
use function str_starts_with;

/**
 * Laravel's container calls the constructor of a class that is a parameter's
 * type or is handed over as `Service::class`. A policy and a seeder it finds by
 * name, and `Event::dispatch()` calls the event's own.
 */
final class ConstructorUsageProvider implements MemberUsageProvider
{
    public function getUsages(Node $node, Scope $scope): array
    {
        $usages = array_map(
            static fn(Name $class): ClassMethodUsage => new ClassMethodUsage(
                UsageOrigin::createRegular($node, $scope),
                new ClassMethodRef($scope->resolveName($class), '__construct', possibleDescendant: false),
            ),
            self::classesBuiltBy($node),
        );

        if ($node instanceof InClassMethodNode && self::isFoundByName($node->getClassReflection())) { // @phpstan-ignore phpstanApi.instanceofAssumption
            $usages[] = new ClassMethodUsage(
                UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Called by the container')),
                new ClassMethodRef($node->getClassReflection()->getName(), '__construct', possibleDescendant: false),
            );
        }

        return $usages;
    }

    private static function isFoundByName(ClassReflection $class): bool
    {
        return $class->is(Seeder::class) || preg_match('/\\\Policies\\\.*Policy$/', $class->getName()) === 1;
    }

    /**
     * @return list<Name>
     */
    private static function classesBuiltBy(Node $node): array
    {
        if ($node instanceof InClassMethodNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            return self::typesOf($node->getOriginalNode()->params);
        }

        if ($node instanceof Closure || $node instanceof ArrowFunction) {
            return self::typesOf($node->params);
        }

        $hands = $node instanceof ClassConstFetch && $node->name instanceof Identifier && $node->name->toLowerString() === 'class';
        $dispatches = $node instanceof StaticCall && $node->name instanceof Identifier && str_starts_with($node->name->toLowerString(), 'dispatch');

        return ($hands || $dispatches) && $node->class instanceof Name && !$node->class->isSpecialClassName() ? [$node->class] : [];
    }

    /**
     * @param array<Param> $parameters
     *
     * @return list<Name>
     */
    private static function typesOf(array $parameters): array
    {
        $types = [];

        foreach ($parameters as $parameter) {
            if ($parameter->type !== null) {
                $types = [...$types, ...array_values((new NodeFinder)->findInstanceOf([$parameter->type], Name::class))];
            }
        }

        return $types;
    }
}
