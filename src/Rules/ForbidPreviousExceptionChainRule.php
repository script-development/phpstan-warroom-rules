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
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Throwable;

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
 * its position or by the key `previous`. An array whose element there is not
 * known, such as `array` or `list<mixed>`, can be a Throwable.
 *
 * Not seen: a class whose marker sits on an ancestor rather than on itself, a
 * parent constructor that chains on the marked class's behalf, a Throwable
 * parameter under another name, and a spread that follows an array whose
 * length varies.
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

        $index = 0;

        foreach ($call->getArgs() as $argument) {
            if ($argument->name !== null) {
                continue;
            }

            if (!$argument->unpack) {
                if ($index === $position) {
                    return $scope->getType($argument->value);
                }

                $index++;

                continue;
            }

            $unpacked = $scope->getType($argument->value);
            $offset = new ConstantIntegerType($position - $index);

            if (!$unpacked->hasOffsetValueType($offset)->no()) {
                return $unpacked->getOffsetValueType($offset);
            }

            $size = $unpacked->getArraySize();

            if (!$size instanceof ConstantIntegerType) {
                return null;
            }

            $index += $size->getValue();
        }

        return null;
    }
}
