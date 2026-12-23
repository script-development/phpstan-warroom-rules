<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidValidationExceptionInActionsRule;

/**
 * @extends RuleTestCase<ForbidValidationExceptionInActionsRule>
 */
final class ForbidValidationExceptionInActionsRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'Actions must not throw Illuminate\Validation\ValidationException; it belongs to the FormRequest. '
        . 'Refuse with a named domain exception that holds its reason and renders its own response.';

    private const string FIXTURES = __DIR__ . '/../Fixtures/ValidationExceptionInAction/';

    public function testFlagsThrowNew(): void
    {
        $this->analyse([self::FIXTURES . 'ThrowsNewValidationException.php'], [
            [self::MESSAGE, 14],
        ]);
    }

    public function testFlagsWithMessagesOnce(): void
    {
        $this->analyse([self::FIXTURES . 'ThrowsWithMessages.php'], [
            [self::MESSAGE, 14],
        ]);
    }

    public function testFlagsAnAliasedNameInAnyCase(): void
    {
        $this->analyse([self::FIXTURES . 'Aliased.php'], [
            [self::MESSAGE, 14],
            [self::MESSAGE, 17],
        ]);
    }

    public function testFlagsASubclass(): void
    {
        $this->analyse([self::FIXTURES . 'ThrowsSubclass.php'], [
            [self::MESSAGE, 14],
            [self::MESSAGE, 18],
            [self::MESSAGE, 21],
        ]);
    }

    public function testFlagsATypedValueARethrowAClosureAndAnUnthrownOne(): void
    {
        $this->analyse([self::FIXTURES . 'OtherShapes.php'], [
            [self::MESSAGE, 13],
            [self::MESSAGE, 21],
            [self::MESSAGE, 28],
            [self::MESSAGE, 34],
            [self::MESSAGE, 39],
        ]);
    }

    public function testFlagsAThrownAssignmentOnce(): void
    {
        $this->analyse([self::FIXTURES . 'ThrowsAnAssignment.php'], [
            [self::MESSAGE, 16],
            [self::MESSAGE, 21],
        ]);
    }

    public function testFlagsAUnionWithAValidationExceptionMember(): void
    {
        $this->analyse([self::FIXTURES . 'ThrowsAUnion.php'], [
            [self::MESSAGE, 15],
        ]);
    }

    public function testIgnoresADomainExceptionAndUnresolvedCalls(): void
    {
        $this->analyse([self::FIXTURES . 'CompliantDomainException.php'], []);
    }

    public function testIgnoresAFormRequest(): void
    {
        $this->analyse([self::FIXTURES . 'OutsideActions.php'], []);
    }

    public function testIgnoresANamespaceThatOnlySharesThePrefixCharacters(): void
    {
        $this->analyse([self::FIXTURES . 'ActionsLegacy.php'], []);
    }

    protected function getRule(): Rule
    {
        return new ForbidValidationExceptionInActionsRule;
    }
}
