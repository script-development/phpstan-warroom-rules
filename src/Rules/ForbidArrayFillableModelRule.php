<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function mb_strtolower;
use function sprintf;

/**
 * Forbids an Eloquent model that declares how it is filled from an array: a
 * `$fillable` or `$guarded` property, or Laravel 13's `#[Fillable]`,
 * `#[Guarded]` or `#[Unguarded]` class attribute. A model sets every field by
 * name, so a wrong or missing field is an error instead of being dropped by
 * `fill()`.
 *
 * Every declaration is reported, whatever its value: `$guarded = ['*']` too,
 * though it repeats the framework's totally-guarded default. A `Pivot` is the
 * one place that value is not the default (`Pivot` itself declares
 * `$guarded = []`), so a pivot that closes mass assignment that way is
 * silenced in the consumer's own `phpstan.neon`, not by removing the line.
 *
 * Attributes are matched by their resolved class name, case-folded, so an
 * aliased import counts and an attribute of another namespace that is also
 * called `Fillable` does not. Laravel 12 has none of the three attributes; the
 * names are compared as strings and the property checks run on both majors.
 *
 * A declaration is reported on the model whose class makes it, at the class
 * line: in its own body, or through a trait it uses (Laravel reads the
 * attributes of a model's direct traits too). A parent model in the app's code
 * is reported at its own declaration, so its children are not reported again.
 * A declaration inherited from a vendor class is not reported: that covers
 * Laravel's own defaults and `Pivot`'s `$guarded = []`, and it is also a known
 * limit, since a model extending a package's base model that declares one is
 * fillable from an array without a report.
 *
 * Doctrine source: ADR-0019 (Explicit Model Hydration).
 *
 * @implements Rule<InClassNode>
 */
final class ForbidArrayFillableModelRule implements Rule
{
    private const string IDENTIFIER = 'forbidArrayFillableModel.massAssignmentDeclared';

    private const array PROPERTIES = ['fillable', 'guarded'];

    private const array ATTRIBUTES = [
        Fillable::class => '#[Fillable]',
        Guarded::class => '#[Guarded]',
        Unguarded::class => '#[Unguarded]',
    ];

    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $classReflection = $node->getClassReflection();

        if (!$classReflection->isSubclassOfClass($this->reflectionProvider->getClass(Model::class))) {
            return [];
        }

        $declarations = [];

        foreach (self::PROPERTIES as $property) {
            if (!$classReflection->hasNativeProperty($property)) {
                continue;
            }

            $reflection = $classReflection->getNativeProperty($property);

            if ($reflection->getDeclaringClass()->getName() === $classReflection->getName() && $reflection->getDeclaringTrait() === null) {
                $declarations[] = '$' . $property;
            }
        }

        foreach ($this->attributeNames($classReflection) as $attribute) {
            $declarations[] = $attribute;
        }

        foreach ($classReflection->getTraits(false) as $trait) {
            foreach (self::PROPERTIES as $property) {
                if ($trait->hasNativeProperty($property)) {
                    $declarations[] = sprintf('$%s through trait %s', $property, $trait->getName());
                }
            }

            foreach ($this->attributeNames($trait) as $attribute) {
                $declarations[] = sprintf('%s through trait %s', $attribute, $trait->getName());
            }
        }

        $errors = [];

        foreach ($declarations as $declaration) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s declares %s, which lets fill() set its fields from an array. Set each field by name; an existing model goes in the baseline (ADR-0019).',
                $classReflection->getName(),
                $declaration,
            ))
                ->identifier(self::IDENTIFIER)
                ->line($node->getStartLine())
                ->build();
        }

        return $errors;
    }

    /**
     * Reads the names as the source writes them. `ClassReflection::getAttributes()`
     * resolves each through the class it names, and dropped a name written in
     * another case in some test orders.
     *
     * @return list<string>
     */
    private function attributeNames(ClassReflection $classReflection): array
    {
        $names = [];

        foreach ($classReflection->getNativeReflection()->getAttributes() as $attribute) {
            foreach (self::ATTRIBUTES as $banned => $label) {
                if (mb_strtolower($attribute->getName()) === mb_strtolower($banned)) {
                    $names[] = $label;
                }
            }
        }

        return $names;
    }
}
