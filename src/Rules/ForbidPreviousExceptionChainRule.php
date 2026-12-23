<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\ArgumentsNormalizer;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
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
 * Doctrine source: emmie PR #458 (`9a3d689ae5`), whose
 * `tests/Architecture/NoPreviousChainTest.php` this replaces.
 *
 * Inside a marked class, two calls construct an exception: a `new` of a
 * Throwable, thrown or not (`new self(...)` in a factory included), and a
 * `parent::__construct()` whose parent is one. Each is reported when the
 * argument bound to the constructor's `$previous` parameter, positional or
 * named, can be anything other than `null`. The argument is bound through the
 * constructor's own signature, so a subclass whose `$previous` is its second
 * parameter is read right, and a third argument that is not `$previous` is not
 * mistaken for it.
 *
 * Not seen: a class whose marker sits on an ancestor rather than on itself, a
 * parent constructor that chains on the marked class's behalf, a Throwable
 * parameter under another name, and an argument list spread from an array.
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
        $bound = $call instanceof New_
            ? ArgumentsNormalizer::reorderNewArguments($acceptor, $call)?->getArgs()
            : ArgumentsNormalizer::reorderStaticCallArguments($acceptor, $call)?->getArgs();

        foreach ($acceptor->getParameters() as $position => $parameter) {
            if ($parameter->getName() !== self::PREVIOUS_PARAMETER) {
                continue;
            }

            $argument = $bound[$position] ?? null;

            if (!$argument instanceof Arg || $scope->getType($argument->value)->isNull()->yes()) {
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
}
