<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Throwable;

use function array_filter;
use function array_unique;
use function array_values;
use function count;
use function min;
use function sprintf;

/**
 * Forbids handing a `$previous` Throwable to an exception constructed in a
 * class whose docblock carries `@no-previous-chain`. Laravel's `report()`
 * serialises the message of every exception `getPrevious()` reaches, and a
 * client exception's message carries part of the response body, so chaining
 * the caught exception writes that body to the error log. The marker names
 * the classes that wrap an API returning personal data (NEN 7510 / AVG).
 *
 * Doctrine source: NEN 7510 / AVG.
 *
 * Inside a marked class, two calls construct an exception: a `new` of a
 * Throwable, thrown or not (`new self(...)` in a factory included), and a
 * `parent::__construct()` whose parent is one. Each is reported when the
 * value that reaches the constructor's `$previous` parameter, positional or
 * named, can be a Throwable. The parameter is found in the constructor's own
 * signature, so a subclass whose `$previous` is its second parameter is read
 * right, and a third argument that is not `$previous` is not mistaken for it.
 * An unpacked array is read inside: the element that lands on `$previous`, by
 * its position or by the key `previous`. Its integer keys do not place an
 * element, since PHP numbers the elements from where the unpack starts. An
 * array whose length varies moves every later element to each position it
 * can land on, and one whose element there is not known, such as `array` or
 * `list<mixed>`, can be a Throwable.
 *
 * Not seen: a class whose marker sits on an ancestor rather than on itself, a
 * parent constructor that chains on the marked class's behalf, and a Throwable
 * parameter under another name.
 *
 * @implements Rule<CallLike>
 */
final class ForbidPreviousExceptionChainRule implements Rule
{
    private const string MARKER = '@no-previous-chain';

    private const string PREVIOUS_PARAMETER = 'previous';

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $classReflection = $scope->getClassReflection();

        if ($classReflection === null || !self::isMarked($classReflection)) {
            return [];
        }

        if ($node instanceof New_) {
            $errors = [];

            foreach ($scope->getType($node)->getObjectClassReflections() as $constructed) {
                $error = $this->checkConstruction($constructed, $node, $classReflection, $scope);

                if ($error !== null) {
                    $errors[] = $error;
                }
            }

            return $errors;
        }

        if (
            $node instanceof StaticCall
            && $node->class instanceof Name
            && $node->class->toLowerString() === 'parent'
            && $node->name instanceof Identifier
            && $node->name->toLowerString() === '__construct'
        ) {
            $parent = $classReflection->getParentClass();

            if ($parent !== null) {
                $error = $this->checkConstruction($parent, $node, $classReflection, $scope);

                return $error === null ? [] : [$error];
            }
        }

        return [];
    }

    private static function isMarked(ClassReflection $classReflection): bool
    {
        foreach ($classReflection->getResolvedPhpDoc()?->getPhpDocNodes() ?? [] as $phpDocNode) {
            if ($phpDocNode->getTagsByName(self::MARKER) !== []) {
                return true;
            }
        }

        return false;
    }

    private function checkConstruction(
        ClassReflection $constructed,
        New_|StaticCall $call,
        ClassReflection $marked,
        Scope $scope,
    ): ?IdentifierRuleError {
        if (!$constructed->implementsInterface(Throwable::class) || !$constructed->hasConstructor()) {
            return null;
        }

        $constructor = $constructed->getConstructor();
        $acceptor = ParametersAcceptorSelector::selectFromArgs(
            $scope,
            $call->getArgs(),
            $constructor->getVariants(),
            $constructor->getNamedArgumentsVariants(),
        );

        foreach ($acceptor->getParameters() as $position => $parameter) {
            if ($parameter->getName() !== self::PREVIOUS_PARAMETER) {
                continue;
            }

            $previous = self::previousType($call, $position, $scope);

            if ($previous === null || (new ObjectType(Throwable::class))->isSuperTypeOf($previous)->no()) {
                return null;
            }

            return RuleErrorBuilder::message(sprintf(
                '%s constructs %s with a $previous Throwable in a class marked @no-previous-chain: report() serialises every getPrevious() message, and a client exception\'s message carries part of the response body.',
                $marked->getDisplayName(),
                $constructed->getDisplayName(),
            ))
                ->identifier('forbidPreviousExceptionChain.chained')
                ->tip('Log what is safe to keep, and construct the exception without $previous.')
                ->build();
        }

        return null;
    }

    /**
     * The type that reaches `$previous`, or null when no argument does. PHP
     * allows only named arguments after an unpack, so an unpacked array fills
     * the positions from where it starts, as many as it has elements, and its
     * string keys name parameters as named arguments do.
     */
    private static function previousType(New_|StaticCall $call, int $position, Scope $scope): ?Type
    {
        $key = new ConstantStringType(self::PREVIOUS_PARAMETER);

        foreach ($call->getArgs() as $argument) {
            if ($argument->name !== null && $argument->name->toString() === self::PREVIOUS_PARAMETER) {
                return $scope->getType($argument->value);
            }

            if ($argument->unpack && !$scope->getType($argument->value)->hasOffsetValueType($key)->no()) {
                return $scope->getType($argument->value)->getOffsetValueType($key);
            }
        }

        $starts = [0];
        $openFrom = null;
        $candidates = [];

        foreach ($call->getArgs() as $argument) {
            if ($argument->name !== null) {
                continue;
            }

            $type = $scope->getType($argument->value);

            if (!$argument->unpack) {
                if ($starts === [$position]) {
                    return $type;
                }

                $starts = [$starts[0] + 1];

                continue;
            }

            $arrays = $type->isConstantArray()->yes() ? $type->getConstantArrays() : [];

            if ($arrays === []) {
                $reach = $openFrom === null ? $starts : [...$starts, $openFrom];
                $starts = [];
                $openFrom = $reach === [] ? null : min($reach);

                if ($openFrom !== null) {
                    $candidates[] = $type->getIterableValueType();
                }

                continue;
            }

            $nextStarts = [];
            $nextOpenFrom = null;

            foreach ($arrays as $array) {
                foreach ($array->getAllArrays() as $shape) {
                    $values = self::positionalValues($shape);
                    $at = static fn(int $i): Type => $shape->isKeyOrderKnown() ? $values[$i] : TypeCombinator::union(...$values);
                    $extra = self::unsealedPositionalValue($shape);
                    $ends = $openFrom === null ? [] : [$openFrom + count($values)];

                    foreach ($starts as $start) {
                        if ($position - $start < count($values)) {
                            $candidates[] = $at($position - $start);
                        } elseif ($extra !== null) {
                            $candidates[] = $extra;
                        }

                        if ($extra === null) {
                            $nextStarts[] = $start + count($values);
                        } else {
                            $ends[] = $start + count($values);
                        }
                    }

                    if ($openFrom !== null) {
                        foreach ($values as $i => $value) {
                            if ($openFrom + $i <= $position) {
                                $candidates[] = $at($i);
                            }
                        }

                        if ($extra !== null && $openFrom + count($values) <= $position) {
                            $candidates[] = $extra;
                        }
                    }

                    if ($ends !== []) {
                        $nextOpenFrom = min([...($nextOpenFrom === null ? [] : [$nextOpenFrom]), ...$ends]);
                    }
                }
            }

            $starts = array_values(array_unique(array_filter($nextStarts, static fn(int $start): bool => $start <= $position)));
            $openFrom = $nextOpenFrom !== null && $nextOpenFrom <= $position ? $nextOpenFrom : null;
        }

        return $candidates === [] ? null : TypeCombinator::union(...$candidates);
    }

    /**
     * The value type of an unsealed shape's extra elements that PHP passes by
     * position after its listed ones, or null when it has none.
     */
    private static function unsealedPositionalValue(ConstantArrayType $shape): ?Type
    {
        $unsealed = $shape->isUnsealed()->yes() ? $shape->getUnsealedTypes() : null;

        return $unsealed === null ? null : $unsealed[1];
    }

    /**
     * The values an unpacked shape passes by position, in its key order: PHP
     * numbers them from where the unpack starts, whatever their keys say.
     *
     * @return list<Type>
     */
    private static function positionalValues(ConstantArrayType $shape): array
    {
        $values = [];

        foreach ($shape->getKeyTypes() as $i => $key) {
            if ($key->isInteger()->yes()) {
                $values[] = $shape->getValueTypes()[$i];
            }
        }

        return $values;
    }
}
