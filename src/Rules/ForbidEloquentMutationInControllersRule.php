<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function in_array;
use function mb_strrpos;
use function mb_strtolower;
use function mb_substr;
use function sprintf;

/**
 * Forbids Eloquent persistence-API calls (`MUTATION_METHODS`) on a `Model`
 * subclass or an Eloquent `Builder` over one, inside a controller namespace.
 * Controllers delegate mutations to Actions, the chokepoint that owns the
 * transaction boundary and the audit-row write (ADR-0011 + ADR-0001 +
 * ADR-0029).
 *
 * Doctrine source: ADR-0011 (Action Class Architecture) + ADR-0019 (Explicit
 * Model Hydration).
 *
 * "Controllers may READ Models, but MUST NOT mutate them": reads (`find`,
 * `where`, `get`, `first`, `paginate`, `pluck`, `count`, `exists`, `query`)
 * stay allowed, because only mutations carry the audit-bypass risk, and
 * route-model binding, ResourceData hydration and policy checks all read Models
 * in the controller.
 *
 * It replaces the consumers' string-match arch tests (`->save(`, `->update([`),
 * which cannot tell `Model::create()` from `Response::create()` or
 * `Model::push()` from `Collection::push()`, and miss `->update($vars)`. The
 * type-aware match here closes those gaps:
 *
 *   1. Namespace gate: the class namespace equals or continues, on the `\`
 *      boundary, one of `controllerNamespacePrefixes` (default
 *      `App\Http\Controllers`). A consumer with controllers elsewhere adds its
 *      prefix in `phpstan.neon`.
 *   2. `MethodCall`: the receiver's type, null removed, must be a subtype of
 *      `Model` or of `Builder`. `isSuperTypeOf()` takes `Builder<User>` as a
 *      `Builder` without unwrapping the generic. Removing null is what lets a
 *      plain `->delete()` on a `?Model` fire: `Post|null` is only a `maybe()`
 *      subtype of `Model`, never `yes()`.
 *   3. `StaticCall`: the class name, resolved through `$scope->resolveName()`,
 *      must be a `Model` subclass (`User::create([...])`, `User::destroy($id)`).
 *      A class expression that is not a literal name (`$class::create(...)`) is
 *      out of scope.
 *
 * The rule registers on `CallLike`, not on `Class_`, so PHPStan hands each call
 * its flow scope: at class-entry scope a receiver born in the method body
 * (`$m = new Model; $m->save();`, a `Builder` in a local variable) resolves to
 * `mixed` and never fires. Per-call registration also reaches trait bodies: a
 * mutation in a trait in a controller namespace fires, and the message names
 * the using class, because PHPStan analyses a trait through each class that
 * uses it.
 *
 * Nullsafe `$m?->delete()` has no `NullsafeMethodCall` branch, on purpose.
 * PHPStan emits a synthetic `MethodCall` (`virtualNullsafeMethodCall`) for
 * every `?->` call, analysed under the non-null assumption, so the plain branch
 * already fires once; a separate branch reports it twice.
 *
 * Dynamic method names (`$model->{$method}()`) would need value-flow analysis
 * and are left to review.
 *
 * @implements Rule<CallLike>
 */
final class ForbidEloquentMutationInControllersRule implements Rule
{
    /**
     * Eloquent persistence-API method names that mutate model or table state.
     * Lower-case: the call's identifier is folded before the lookup, because PHP
     * dispatches method names case-insensitively.
     *
     * @var list<string>
     */
    private const array MUTATION_METHODS = [
        'save', 'saveorfail', 'savequietly',
        'update', 'updateorfail', 'updatequietly',
        'delete', 'deleteorfail',
        'forcedelete', 'forcedeletequietly',
        'destroy', 'create', 'createorfirst', 'firstorcreate', 'updateorcreate',
        'fill', 'forcefill',
        'push', 'pushquietly',
        'restore', 'restorequietly', 'restoreorcreate',
        'touch', 'touchquietly',
    ];

    /** @var list<string> */
    private array $controllerNamespacePrefixes;

    /**
     * @param list<string> $controllerNamespacePrefixes
     */
    public function __construct(
        array $controllerNamespacePrefixes = ['App\Http\Controllers'],
    ) {
        $this->controllerNamespacePrefixes = NamespacePrefix::normalise($controllerNamespacePrefixes);
    }

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null || !$this->namespaceIsController($namespace)) {
            return [];
        }

        $modelType = new ObjectType(Model::class);
        $builderType = new ObjectType(EloquentBuilder::class);

        if ($node instanceof MethodCall) {
            $violation = $this->checkInstanceCall($node, $scope, $modelType, $builderType);
        } elseif ($node instanceof StaticCall) {
            $violation = $this->checkStaticCall($node, $scope, $modelType);
        } else {
            return [];
        }

        if ($violation === null) {
            return [];
        }

        // A call outside any class has no controller to name.
        $classReflection = $scope->getClassReflection();

        if ($classReflection === null) {
            return [];
        }

        return [$this->buildError($classReflection->getName(), $violation)];
    }

    private function namespaceIsController(string $namespace): bool
    {
        return NamespacePrefix::containsAny($this->controllerNamespacePrefixes, $namespace);
    }

    /**
     * @return array{type: string, method: string, node: MethodCall}|null
     */
    private function checkInstanceCall(
        MethodCall $node,
        Scope $scope,
        ObjectType $modelType,
        ObjectType $builderType,
    ): ?array {
        if (!$node->name instanceof Identifier) {
            return null;
        }

        $methodName = $node->name->toString();

        if (!in_array(mb_strtolower($methodName), self::MUTATION_METHODS, true)) {
            return null;
        }

        $receiverType = TypeCombinator::removeNull($scope->getType($node->var));

        $receiverFqcn = $this->matchedReceiverFqcn($receiverType, $modelType, $builderType);

        if ($receiverFqcn === null) {
            return null;
        }

        return ['type' => $receiverFqcn, 'method' => $methodName, 'node' => $node];
    }

    /**
     * @return array{type: string, method: string, node: StaticCall}|null
     */
    private function checkStaticCall(StaticCall $node, Scope $scope, ObjectType $modelType): ?array
    {
        if (!$node->name instanceof Identifier) {
            return null;
        }

        $methodName = $node->name->toString();

        if (!in_array(mb_strtolower($methodName), self::MUTATION_METHODS, true)) {
            return null;
        }

        if (!$node->class instanceof Name) {
            return null;
        }

        $resolvedFqcn = $scope->resolveName($node->class);
        $resolvedType = new ObjectType($resolvedFqcn);

        if (!$modelType->isSuperTypeOf($resolvedType)->yes()) {
            return null;
        }

        return ['type' => $resolvedFqcn, 'method' => $methodName, 'node' => $node];
    }

    /**
     * The receiver's class for the message, or null if it is no Model or Builder.
     */
    private function matchedReceiverFqcn(Type $receiverType, ObjectType $modelType, ObjectType $builderType): ?string
    {
        if ($modelType->isSuperTypeOf($receiverType)->yes()) {
            $referenced = $receiverType->getReferencedClasses();

            return $referenced[0] ?? Model::class;
        }

        if ($builderType->isSuperTypeOf($receiverType)->yes()) {
            $referenced = $receiverType->getReferencedClasses();

            return $referenced[0] ?? EloquentBuilder::class;
        }

        return null;
    }

    /**
     * @param array{type: string, method: string, node: MethodCall|StaticCall} $violation
     */
    private function buildError(string $classFqcn, array $violation): IdentifierRuleError
    {
        $message = sprintf(
            'Controller %s must not call Eloquent persistence method %s() on %s — delegate to an Action (ADR-0011 + ADR-0019).',
            $classFqcn,
            $violation['method'],
            $this->shortName($violation['type']),
        );

        return RuleErrorBuilder::message($message)
            ->identifier('forbidEloquentMutationInControllers.eloquentMutationInController')
            ->line($violation['node']->getStartLine())
            ->build();
    }

    private function shortName(string $fqcn): string
    {
        $pos = mb_strrpos($fqcn, '\\');

        if ($pos === false) {
            return $fqcn;
        }

        return mb_substr($fqcn, $pos + 1);
    }
}
