<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Database\Seeder;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

use function array_map;
use function array_values;
use function in_array;
use function preg_match;
use function str_ends_with;

/**
 * Laravel's container calls the constructor of a class that is the type of a
 * parameter it fills in, or whose `Service::class` goes into a call, an
 * attribute or a list. A policy and a seeder it finds by name.
 */
final class ConstructorUsageProvider implements MemberUsageProvider
{
    /** Beside a controller's: a command, job, listener or middleware, a provider, a seeder and a form request. */
    private const array FILLED_IN = ['__construct', '__invoke', 'after', 'authorize', 'boot', 'handle', 'rules', 'run'];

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
     * Whether Laravel fills in this method's parameters from the container.
     */
    private static function isFilledIn(MethodReflection $method): bool
    {
        return in_array($method->getName(), self::FILLED_IN, true)
            || ($method->isPublic() && str_ends_with($method->getDeclaringClass()->getName(), 'Controller'));
    }

    /**
     * @return list<Name>
     */
    private static function classesBuiltBy(Node $node): array
    {
        if ($node instanceof InClassMethodNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
            return self::isFilledIn($node->getMethodReflection()) ? self::typesOf($node->getOriginalNode()->params) : [];
        }

        if ($node instanceof Closure || $node instanceof ArrowFunction) {
            return self::typesOf($node->params);
        }

        $handed = match (true) {
            $node instanceof CallLike => $node->getArgs(),
            $node instanceof Attribute => $node->args,
            $node instanceof Array_ => $node->items,
            default => [],
        };
        $classes = [];

        foreach ($handed as $item) {
            $value = $item->value;

            if ($value instanceof ClassConstFetch && $value->class instanceof Name && !$value->class->isSpecialClassName() && $value->name instanceof Identifier && $value->name->toLowerString() === 'class') {
                $classes[] = $value->class;
            }
        }

        return $classes;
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
