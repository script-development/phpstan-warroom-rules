<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidBlindAssertNothingSentRule;

/**
 * @extends RuleTestCase<ForbidBlindAssertNothingSentRule>
 */
final class ForbidBlindAssertNothingSentRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/BlindAssertNothingSent/';

    private const string NO_PLAIN_FAKE = 'Http::assertNothingSent() can pass while a request was sent: only a plain Http::fake() records every request. Add Http::fake() to this test, after its patterned fakes and before the code it tests: Laravel takes the first fake that answers.';

    private const string PLAIN_FAKE_FIRST = 'A plain Http::fake() comes before a patterned one in this test and switches it off: Laravel takes the first fake that answers. Put the plain Http::fake() after the patterned ones.';

    public function testReportsAnAssertionThatCannotSeeEveryRequestAndAPlainFakeBeforeAPattern(): void
    {
        $this->analyse([self::FIXTURES . 'PestReported.php'], [
            [self::NO_PLAIN_FAKE, 11],
            [self::NO_PLAIN_FAKE, 16],
            [self::NO_PLAIN_FAKE, 21],
            [self::NO_PLAIN_FAKE, 26],
            [self::NO_PLAIN_FAKE, 29],
            [self::NO_PLAIN_FAKE, 32],
            [self::PLAIN_FAKE_FIRST, 39],
            [self::NO_PLAIN_FAKE, 43],
            [self::NO_PLAIN_FAKE, 48],
            [self::NO_PLAIN_FAKE, 55],
            [self::PLAIN_FAKE_FIRST, 65],
            [self::PLAIN_FAKE_FIRST, 71],
            [self::NO_PLAIN_FAKE, 76],
            [self::PLAIN_FAKE_FIRST, 90],
            [self::NO_PLAIN_FAKE, 103],
        ]);
    }

    public function testLeavesAPlainFakeAfterThePatternsAndWhatIsNoTestAlone(): void
    {
        $this->analyse([self::FIXTURES . 'PestNotReported.php'], []);
    }

    public function testReadsTheHookOfTheFile(): void
    {
        $this->analyse([self::FIXTURES . 'PestFileHook.php'], []);
    }

    public function testReadsPhpUnitTestsAndTheirSetUp(): void
    {
        $this->analyse([self::FIXTURES . 'PhpUnitTests.php'], [
            [self::NO_PLAIN_FAKE, 16],
            [self::NO_PLAIN_FAKE, 22],
            [self::NO_PLAIN_FAKE, 30],
            [self::PLAIN_FAKE_FIRST, 64],
        ]);
    }

    protected function getRule(): Rule
    {
        return new ForbidBlindAssertNothingSentRule;
    }
}
