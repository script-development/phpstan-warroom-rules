<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Contracts\Routing\ResponseFactory;
use JsonSerializable;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use Symfony\Component\HttpFoundation\JsonResponse;

use function array_shift;
use function str_ends_with;

/**
 * JSON encoding reads each public property of the object it is given, and of
 * every object below it. The detector follows `json_encode($object)` only;
 * this adds the JSON responses, objects inside an array or a collection, what
 * a controller returns, and what a `JsonSerializable` holds.
 */
final class JsonPayloadUsageProvider implements MemberUsageProvider
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getUsages(Node $node, Scope $scope): array
    {
        if ($node instanceof Class_) {
            return $this->heldBySerializable($node, $scope);
        }

        $payload = $this->payload($node, $scope);

        return $payload === null ? [] : $this->reads($payload->getReferencedClasses(), $node, $scope);
    }

    private function payload(Node $node, Scope $scope): ?Type
    {
        if ($node instanceof Return_) {
            return $node->expr !== null && $this->inControllerAction($scope) ? $scope->getType($node->expr) : null;
        }

        if (!$node instanceof New_ && !$node instanceof StaticCall && !$node instanceof MethodCall && !$node instanceof FuncCall) {
            return null;
        }

        if ($node->isFirstClassCallable() || !$this->encodes($node, $scope)) {
            return null;
        }

        $argument = $node->getArgs()[0] ?? null;

        return $argument === null ? null : $scope->getType($argument->value);
    }

    /**
     * What a controller's action returns that is no response, Laravel sends as JSON.
     */
    private function inControllerAction(Scope $scope): bool
    {
        $function = $scope->getFunction();

        return !$scope->isInAnonymousFunction()
            && $function instanceof MethodReflection
            && $function->isPublic()
            && str_ends_with($scope->getClassReflection()?->getName() ?? '', 'Controller');
    }

    private function encodes(FuncCall|MethodCall|New_|StaticCall $node, Scope $scope): bool
    {
        if ($node instanceof FuncCall) {
            return $node->name instanceof Name && $node->name->toLowerString() === 'json_encode';
        }

        if ($node instanceof New_) {
            return $node->class instanceof Name && $this->is($scope->resolveName($node->class), JsonResponse::class);
        }

        if (!$node->name instanceof Identifier) {
            return false;
        }

        if ($node instanceof StaticCall) {
            return $node->name->toLowerString() === '__construct'
                && $node->class instanceof Name
                && $this->is($scope->resolveName($node->class), JsonResponse::class);
        }

        return $node->name->toLowerString() === 'json'
            && (new ObjectType(ResponseFactory::class))->isSuperTypeOf($scope->getType($node->var))->yes();
    }

    private function is(string $class, string $parent): bool
    {
        return $this->reflectionProvider->hasClass($class) && $this->reflectionProvider->getClass($class)->is($parent);
    }

    /**
     * @return list<ClassPropertyUsage>
     */
    private function heldBySerializable(Class_ $node, Scope $scope): array
    {
        if ($node->namespacedName === null) {
            return [];
        }

        $class = $this->reflectionProvider->getClass($node->namespacedName->toString());

        return $class->implementsInterface(JsonSerializable::class) ? $this->reads($this->heldClasses($class), $node, $scope) : [];
    }

    /**
     * @param array<string> $classes
     *
     * @return list<ClassPropertyUsage>
     */
    private function reads(array $classes, Node $node, Scope $scope): array
    {
        $usages = [];
        $seen = [];

        while (($name = array_shift($classes)) !== null) {
            if (isset($seen[$name]) || !$this->reflectionProvider->hasClass($name)) {
                continue;
            }

            $seen[$name] = true;
            $class = $this->reflectionProvider->getClass($name);
            $classes = [...$classes, ...$this->heldClasses($class)];

            if (!$class->implementsInterface(JsonSerializable::class)) {
                $usages[] = new ClassPropertyUsage(
                    UsageOrigin::createRegular($node, $scope),
                    new ClassPropertyRef($name, null, possibleDescendant: !$class->isFinalByKeyword()),
                    AccessType::READ,
                );
            }
        }

        return $usages;
    }

    /**
     * @return list<string>
     */
    private function heldClasses(ClassReflection $class): array
    {
        $classes = [];

        foreach ($class->getNativeReflection()->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $classes = [...$classes, ...$class->getNativeProperty($property->getName())->getReadableType()->getReferencedClasses()];
        }

        return $classes;
    }
}
