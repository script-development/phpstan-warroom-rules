<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use ScriptDevelopment\PhpstanWarroomRules\Support\ResourceDataBaseClass;

use function array_map;
use function in_array;
use function mb_strtolower;
use function sprintf;

/**
 * Forbids a `ResourceData` subclass from loading relations itself: a call to
 * one of Eloquent's `load*()` methods (`load()`, `loadMissing()`,
 * `loadCount()`, `loadSum()` and the rest of that family) on a model or an
 * Eloquent collection, anywhere in the class. The caller loads the relations
 * the class lists in `EAGER_LOAD`, and the class only reads them. A resource
 * that loads for itself runs its queries once per row when a list endpoint
 * builds it for each model.
 *
 * Doctrine source: ADR-0009, amendment of 2026-07-03.
 *
 * Scope: classes whose ancestor chain includes the configured base FQCN
 * (`resourceDataBaseClass`, shared with `EnforceResourceDataValidatorOptInRule`).
 * The base itself is not read. `loadMissing()` is reported too: it does
 * nothing when the caller did its job, and runs a query per row when it
 * did not. The receiver is matched by type, so a relation read from the model
 * and a collection built in the class count, and a `load()` on anything that
 * is not an Eloquent model or collection does not. A union counts when one of
 * its members is a model or collection.
 *
 * A nullsafe call (`?->load()`) is read through the `MethodCall` PHPStan
 * builds for it, so it is reported once. A dynamic name (`->{'load'}()`) is
 * read through its constant string values; one with none is not read.
 *
 * @implements Rule<MethodCall>
 */
final class ForbidRelationLoadInResourceDataRule implements Rule
{
    /** Eloquent's public loading methods on `Model` and `Eloquent\Collection`, folded. */
    private const array LOAD_METHODS = [
        'load',
        'loadaggregate',
        'loadavg',
        'loadcount',
        'loadexists',
        'loadmax',
        'loadmin',
        'loadmissing',
        'loadmissingrelationshipchain',
        'loadmorph',
        'loadmorphaggregate',
        'loadmorphavg',
        'loadmorphcount',
        'loadmorphmax',
        'loadmorphmin',
        'loadmorphsum',
        'loadsum',
    ];

    private string $resourceDataBaseClass;

    public function __construct(
        private ReflectionProvider $reflectionProvider,
        ?string $resourceDataBaseClass = null,
    ) {
        $this->resourceDataBaseClass = ResourceDataBaseClass::resolve($reflectionProvider, $resourceDataBaseClass);
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $method = self::loadMethod($node, $scope);

        if ($method === null) {
            return [];
        }

        $classReflection = $scope->getClassReflection();

        if ($classReflection === null || !$this->extendsResourceDataBase($classReflection)) {
            return [];
        }

        if (!self::canBeAModelOrCollection(TypeCombinator::removeNull($scope->getType($node->var)))) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '%s calls %s(): a ResourceData class reads the relations its caller loaded and never loads them itself, or a list runs its queries once per row (ADR-0009). '
                . 'List the relation in EAGER_LOAD and load it where the models are fetched.',
                $classReflection->getName(),
                $method,
            ))
                ->identifier('forbidRelationLoadInResourceData.loadsOwnRelation')
                ->line($node->getStartLine())
                ->build(),
        ];
    }

    private static function canBeAModelOrCollection(Type $receiver): bool
    {
        foreach ($receiver instanceof UnionType ? $receiver->getTypes() : [$receiver] as $branch) {
            if ((new ObjectType(Model::class))->isSuperTypeOf($branch)->yes() || (new ObjectType(Collection::class))->isSuperTypeOf($branch)->yes()) {
                return true;
            }
        }

        return false;
    }

    private static function loadMethod(MethodCall $node, Scope $scope): ?string
    {
        $names = $node->name instanceof Identifier
            ? [$node->name->toString()]
            : array_map(static fn(ConstantStringType $name): string => $name->getValue(), $scope->getType($node->name)->getConstantStrings());

        foreach ($names as $name) {
            if (in_array(mb_strtolower($name), self::LOAD_METHODS, true)) {
                return $name;
            }
        }

        return null;
    }

    private function extendsResourceDataBase(ClassReflection $classReflection): bool
    {
        if (!$this->reflectionProvider->hasClass($this->resourceDataBaseClass)) {
            return false;
        }

        return $classReflection->isSubclassOfClass(
            $this->reflectionProvider->getClass($this->resourceDataBaseClass),
        );
    }
}
