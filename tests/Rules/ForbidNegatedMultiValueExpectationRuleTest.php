<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidNegatedMultiValueExpectationRule;

use function sprintf;

/**
 * @extends RuleTestCase<ForbidNegatedMultiValueExpectationRule>
 */
final class ForbidNegatedMultiValueExpectationRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/NegatedMultiValueExpectation/';

    public function testReportsANegatedExpectationGivenSeveralValues(): void
    {
        $this->analyse(
            [self::FIXTURES . 'Reported.php'],
            [
                [self::message('toContain', 'toContain'), 11],
                [self::message('toContain', 'toContain'), 12],
                [self::message('toContainEqual', 'toContainEqual'), 13],
                [self::message('toContain', 'toContain'), 14],
                [self::message('toContain', 'toContain'), 15],
                [self::message('toContain', 'toContain'), 16],
                [self::message('toContain', 'toContain'), 17],
                [self::message('ToContain', 'ToContain'), 18],
                [self::message('toHaveProperties', 'toHaveProperty'), 19],
                [self::message('toHaveProperties', 'toHaveProperty'), 20],
                [self::message('toHaveProperties', 'toHaveProperty'), 21],
                [self::message('toHaveProperties', 'toHaveProperty'), 22],
                [self::message('toContain', 'toContain'), 23],
                [self::message('toContain', 'toContain'), 24],
                [self::message('toContain', 'toContain'), 26],
                [self::message('toContain', 'toContain'), 30],
            ],
        );
    }

    public function testLeavesOneValueAPositiveExpectationAndToHaveKeysAlone(): void
    {
        $this->analyse([self::FIXTURES . 'NotReported.php'], []);
    }

    public function testReportsAValueInTheSecondPlaceOfANegatedToHaveKeyOrToHaveProperty(): void
    {
        $this->analyse(
            [self::FIXTURES . 'ValueInSecondPlace.php'],
            [
                [self::secondPlace('toHaveKey', 'key'), 11],
                [self::secondPlace('toHaveProperty', 'property'), 12],
                [self::secondPlace('toHaveKey', 'key'), 13],
                [self::secondPlace('toHaveKey', 'key'), 14],
                [self::secondPlace('ToHaveKey', 'key'), 15],
                [self::secondPlace('toHaveKey', 'key'), 16],
                [self::secondPlace('toHaveKey', 'key'), 17],
                [self::secondPlace('toHaveKey', 'key'), 18],
                [self::secondPlace('toHaveKey', 'key'), 19],
                [self::secondPlace('toHaveKey', 'key'), 23],
                [self::secondPlace('toHaveKey', 'key'), 24],
                [self::secondPlace('toHaveProperty', 'property'), 25],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new ForbidNegatedMultiValueExpectationRule;
    }

    private static function secondPlace(string $written, string $what): string
    {
        return sprintf(
            'A negated %1$s() with a second or a spread argument can pass while the %2$s is there: Pest reads the second as the value it holds. Drop it, or give an explanation by name (message: \'<explanation>\'). To refuse one value only, read the value and negate that: expect($value)->not->toBe(<value>).',
            $written,
            $what,
        );
    }

    private static function message(string $written, string $single): string
    {
        return sprintf(
            'A negated %1$s() with several values fails only when all of them are there. Negate each value on its own (->not->%2$s(a)->not->%2$s(b)); to keep an explanation, assert str_contains() or in_array() with ->toBeFalse(\'<explanation>\').',
            $written,
            $single,
        );
    }
}
