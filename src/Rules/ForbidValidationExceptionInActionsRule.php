<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Validation\ValidationException;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeUtils;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function in_array;

/**
 * Forbids `Illuminate\Validation\ValidationException`, and every subclass of
 * it, inside a class whose namespace sits in or under `App\Actions`. That
 * exception belongs to the FormRequest: it answers a malformed form with a
 * field error bag. An Action that refuses on its business rules throws a named
 * domain exception that holds its reason and renders its own response, so the
 * refusal has its own name instead of posing as a form error.
 *
 * Doctrine source: war-room §Architectural Principles — Explicit over implicit
 * (#1) + Form Request → DTO → Action pipeline (#3).
 *
 * Reported, each once, wherever it stands in an Action (closures included):
 *
 *   - `new ValidationException(...)`, thrown or not;
 *   - `ValidationException::withMessages(...)`, thrown or not;
 *   - a `throw` of any other expression whose type is a `ValidationException`:
 *     a typed variable, a rethrow from a `catch`, a subclass's own named
 *     constructor, a union with a `ValidationException` member.
 *
 * The class is matched by type, so an aliased import, a fully-qualified name
 * and a subclass all count.
 *
 * Known limit: only code inside the Action is read. A guard or helper class
 * the Action calls that throws it, and the framework's own `validate()` calls,
 * are not reported. A static call whose class or method name is an
 * expression (`$class::withMessages()`) is not resolved either.
 *
 * @implements Rule<Expr>
 */
final class ForbidValidationExceptionInActionsRule implements Rule
{
    private const string VALIDATION_EXCEPTION = ValidationException::class;

    private const array FACTORY_METHODS = ['withmessages'];

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null || !NamespacePrefix::contains(NamespacePrefix::ACTIONS, $namespace)) {
            return [];
        }

        if (!$this->raisesValidationException($node, $scope)) {
            return [];
        }

        return [$this->buildError($node)];
    }

    private function raisesValidationException(Expr $node, Scope $scope): bool
    {
        if ($node instanceof Throw_) {
            // A created one is reported where it is created, also inside an
            // assignment or a ternary in the operand.
            return !$this->operandCreatesValidationException($node->expr, $scope)
                && $this->isValidationException($scope->getType($node->expr));
        }

        return $this->createsValidationException($node, $scope);
    }

    private function operandCreatesValidationException(Expr $operand, Scope $scope): bool
    {
        return (new NodeFinder)->findFirst(
            $operand,
            fn(Node $inner): bool => $inner instanceof Expr && $this->createsValidationException($inner, $scope),
        ) !== null;
    }

    private function createsValidationException(Expr $expr, Scope $scope): bool
    {
        if ($expr instanceof New_) {
            return $this->isValidationException($scope->getType($expr));
        }

        if (!$expr instanceof StaticCall || !$expr->name instanceof Identifier || !$expr->class instanceof Name) {
            return false;
        }

        return in_array($expr->name->toLowerString(), self::FACTORY_METHODS, true)
            && $this->isValidationException(new ObjectType($scope->resolveName($expr->class)));
    }

    /**
     * By union member, not `maybe()`: a union holding a ValidationException
     * counts, and a broader type such as `Exception` does not.
     */
    private function isValidationException(Type $type): bool
    {
        $validationException = new ObjectType(self::VALIDATION_EXCEPTION);

        foreach (TypeUtils::flattenTypes($type) as $member) {
            if ($validationException->isSuperTypeOf($member)->yes()) {
                return true;
            }
        }

        return false;
    }

    private function buildError(Expr $node): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            'Actions must not throw Illuminate\Validation\ValidationException; it belongs to the FormRequest. '
            . 'Refuse with a named domain exception that holds its reason and renders its own response.',
        )
            ->identifier('forbidValidationExceptionInActions.validationExceptionInAction')
            ->line($node->getStartLine())
            ->build();
    }
}
