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
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function mb_strlen;
use function mb_strrpos;
use function mb_strtolower;
use function mb_substr;
use function sprintf;
use function str_replace;
use function str_starts_with;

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
 * called `Fillable` does not. The names are compared as strings: Laravel 12
 * has none of the three classes.
 *
 * A declaration is reported on the model whose class makes it, at the class
 * line: in its own body, or through a trait it uses (Laravel reads the
 * attributes of a model's direct traits too). A parent model in the app's code
 * is reported at its own declaration, so its children are not reported again.
 * A model that declares none of the five itself is reported for the nearest
 * vendor parent that does, such as Cashier's `Subscription` with its
 * `$guarded = []`: no declaration in the app's code would surface it. Laravel's
 * own `Illuminate\Database\Eloquent` classes are never reported, so the
 * framework's defaults and `Pivot`'s `$guarded = []` stay silent.
 *
 * Doctrine source: ADR-0019 (Explicit Model Hydration).
 *
 * @implements Rule<InClassNode>
 */
final class ForbidArrayFillableModelRule implements Rule
{
    private const string IDENTIFIER = 'forbidArrayFillableModel.massAssignmentDeclared';

    private const array PROPERTIES = ['fillable', 'guarded'];

    private const string ELOQUENT_NAMESPACE = 'Illuminate\Database\Eloquent';

    private const string VENDOR_SEGMENT = '/vendor/';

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

        $declarations = $this->declarationsOf($classReflection);

        if ($declarations === []) {
            $declarations = $this->vendorInheritedDeclarations($classReflection);
        }

        $errors = [];

        foreach ($declarations as $declaration) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s declares %s, which sets how fill() mass-assigns its fields. Set each field by name; an existing model goes in the baseline (ADR-0019).',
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
     * @return list<string>
     */
    private function declarationsOf(ClassReflection $classReflection): array
    {
        $declarations = [];

        foreach (self::PROPERTIES as $property) {
            if ($classReflection->getNativeProperty($property)->getDeclaringClass()->getName() === $classReflection->getName()) {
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

        return $declarations;
    }

    /**
     * Laravel reads a property from the nearest class that declares it, and an
     * attribute from the nearest parent or parent's trait that carries it, so
     * the walk stops at the first parent that declares one: a parent in the
     * app's code is reported at its own declaration.
     *
     * @return list<string>
     */
    private function vendorInheritedDeclarations(ClassReflection $model): array
    {
        for ($parent = $model->getParentClass(); $parent !== null; $parent = $parent->getParentClass()) {
            if (NamespacePrefix::contains(self::ELOQUENT_NAMESPACE, $parent->getName())) {
                return [];
            }

            $declarations = $this->declarationsOf($parent);

            if ($declarations === []) {
                continue;
            }

            if (!$this->isVendorClassOf($parent, $model)) {
                return [];
            }

            $inherited = [];

            foreach ($declarations as $declaration) {
                $inherited[] = sprintf('%s through parent %s', $declaration, $parent->getName());
            }

            return $inherited;
        }

        return [];
    }

    /**
     * A class whose file sits in a `vendor/` folder the model's own file is
     * not in. Comparing the folder, not only the segment, keeps an app checked
     * out under some `vendor/` path from counting its own classes as vendor.
     */
    private function isVendorClassOf(ClassReflection $parent, ClassReflection $model): bool
    {
        $parentFile = $parent->getFileName();

        if ($parentFile === null) {
            return false;
        }

        $parentFile = str_replace('\\', '/', $parentFile);
        $vendorAt = mb_strrpos($parentFile, self::VENDOR_SEGMENT);

        if ($vendorAt === false) {
            return false;
        }

        $vendorFolder = mb_substr($parentFile, 0, $vendorAt + mb_strlen(self::VENDOR_SEGMENT));

        return !str_starts_with(str_replace('\\', '/', (string) $model->getFileName()), $vendorFolder);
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
