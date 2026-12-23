<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Routing\Route;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;

use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function lcfirst;
use function mb_strrpos;
use function mb_substr;
use function str_contains;
use function str_replace;
use function ucwords;

/**
 * Marks the policy method that a route's `->can($ability, $models)` reaches.
 * Laravel picks the policy from the first model: a class name, or the name of
 * a route parameter, whose class is the type of the action's parameter of the
 * same name.
 */
final class RouteAbilityUsageProvider implements MemberUsageProvider
{
    /** @var array<string, int> route method => position of its action argument */
    private const array ACTION_ARGUMENT = [
        'get' => 1,
        'post' => 1,
        'put' => 1,
        'patch' => 1,
        'delete' => 1,
        'options' => 1,
        'any' => 1,
        'match' => 2,
    ];

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof MethodCall || !$node->name instanceof Identifier || $node->name->toLowerString() !== 'can') {
            return [];
        }

        $args = $node->getArgs();

        if (count($args) < 2 || !(new ObjectType(Route::class))->isSuperTypeOf($scope->getType($node->var))->yes()) {
            return [];
        }

        $models = $scope->getType($args[1]->value);
        $first = $models->isArray()->yes() ? $models->getOffsetValueType(new ConstantIntegerType(0)) : $models;
        $usages = [];

        foreach ($this->policies($first, $node, $scope) as $policy) {
            foreach ($scope->getType($args[0]->value)->getConstantStrings() as $ability) {
                $usages[] = new ClassMethodUsage(
                    UsageOrigin::createRegular($node, $scope),
                    new ClassMethodRef($policy, $this->policyMethod($ability->getValue()), possibleDescendant: false),
                );
            }
        }

        return $usages;
    }

    /**
     * @return list<string>
     */
    private function policies(Type $model, MethodCall $can, Scope $scope): array
    {
        $policies = [];

        foreach ($model->getConstantStrings() as $name) {
            $models = str_contains($name->getValue(), '\\')
                ? [$name->getValue()]
                : $this->boundModels($name->getValue(), $can, $scope);

            foreach ($models as $class) {
                $policy = $this->guessPolicy($class);

                if ($policy !== null) {
                    $policies[] = $policy;
                }
            }
        }

        return array_values(array_unique($policies));
    }

    /**
     * @return list<string>
     */
    private function boundModels(string $parameter, MethodCall $can, Scope $scope): array
    {
        $route = $can->var;

        while ($route instanceof MethodCall && !$this->isRouteDefinition($route)) {
            $route = $route->var;
        }

        if (!($route instanceof MethodCall || $route instanceof StaticCall) || !$this->isRouteDefinition($route)) {
            return [];
        }

        $action = $route->getArgs()[self::ACTION_ARGUMENT[$route->name->toLowerString()]] ?? null;

        if ($action === null) {
            return [];
        }

        $models = [];

        foreach ($this->actionMethods($scope->getType($action->value)) as [$controller, $method]) {
            if (!$this->reflectionProvider->hasClass($controller)) {
                continue;
            }

            $class = $this->reflectionProvider->getClass($controller);

            if (!$class->hasNativeMethod($method)) {
                continue;
            }

            foreach ($class->getNativeMethod($method)->getOnlyVariant()->getParameters() as $actionParameter) {
                if ($actionParameter->getName() === $parameter) {
                    $models = [...$models, ...TypeCombinator::removeNull($actionParameter->getType())->getObjectClassNames()];
                }
            }
        }

        return $models;
    }

    /**
     * @phpstan-assert-if-true Identifier $call->name
     */
    private function isRouteDefinition(MethodCall|StaticCall $call): bool
    {
        return $call->name instanceof Identifier && isset(self::ACTION_ARGUMENT[$call->name->toLowerString()]);
    }

    /**
     * @return list<array{string, string}>
     */
    private function actionMethods(Type $action): array
    {
        $methods = [];

        foreach ($action->getConstantArrays() as $pair) {
            $values = $pair->getValueTypes();

            if (count($values) !== 2) {
                continue;
            }

            foreach ($values[0]->getConstantStrings() as $controller) {
                foreach ($values[1]->getConstantStrings() as $method) {
                    $methods[] = [$controller->getValue(), $method->getValue()];
                }
            }
        }

        foreach ($action->getConstantStrings() as $controller) {
            $parts = explode('@', $controller->getValue(), 2);
            $methods[] = [$parts[0], $parts[1] ?? '__invoke'];
        }

        return $methods;
    }

    /**
     * Laravel's `Gate::guessPolicyName()`: the first of these that exists.
     */
    private function guessPolicy(string $model): ?string
    {
        $separator = mb_strrpos($model, '\\');

        if ($separator === false) {
            return null;
        }

        $directory = mb_substr($model, 0, $separator);
        $policy = mb_substr($model, $separator + 1) . 'Policy';
        $segments = explode('\\', $directory);
        $candidates = [];

        if (str_contains($directory, '\Models\\')) {
            $candidates[] = str_replace('\Models\\', '\Models\Policies\\', $directory) . '\\' . $policy;
            $candidates[] = str_replace('\Models\\', '\Policies\\', $directory) . '\\' . $policy;
        }

        for ($depth = count($segments); $depth >= 1; $depth--) {
            $candidates[] = implode('\\', array_slice($segments, 0, $depth)) . '\Policies\\' . $policy;
        }

        foreach ($candidates as $candidate) {
            if ($this->reflectionProvider->hasClass($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function policyMethod(string $ability): string
    {
        return str_contains($ability, '-') ? lcfirst(str_replace('-', '', ucwords($ability, '-'))) : $ability;
    }
}
