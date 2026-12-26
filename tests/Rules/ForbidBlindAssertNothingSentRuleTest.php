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

    private const string NO_PLAIN_FAKE = 'Http::assertNothingSent() can pass while a request was sent: only a plain Http::fake() records every request. Add Http::fake() to this test, after its patterned fakes, because Laravel takes the first fake that answers, and before the code the test runs, because a fake empties the record.';

    private const string EMPTIED_RECORD = 'This Http::assertNothingSent() can never fail: the Http::fake() right before it empties the record of sent requests. Put the fake before the code this test runs.';

    private const string PLAIN_FAKE_FIRST = 'A plain Http::fake() comes before a patterned one in this test and switches it off: Laravel takes the first fake that answers. Put the plain Http::fake() after the patterned ones.';

    public function testReportsAnAssertionThatCannotSeeEveryRequestAndAPlainFakeBeforeAPattern(): void
    {
        $this->analyse([self::FIXTURES . 'PestReported.php'], [
            [self::NO_PLAIN_FAKE, 11],
            [self::NO_PLAIN_FAKE, 16],
            [self::NO_PLAIN_FAKE, 22],
            [self::NO_PLAIN_FAKE, 28],
            [self::NO_PLAIN_FAKE, 31],
            [self::NO_PLAIN_FAKE, 34],
            [self::PLAIN_FAKE_FIRST, 42],
            [self::NO_PLAIN_FAKE, 46],
            [self::NO_PLAIN_FAKE, 51],
            [self::NO_PLAIN_FAKE, 59],
            [self::PLAIN_FAKE_FIRST, 70],
            [self::PLAIN_FAKE_FIRST, 77],
            [self::NO_PLAIN_FAKE, 82],
            [self::PLAIN_FAKE_FIRST, 96],
            [self::NO_PLAIN_FAKE, 109],
            [self::NO_PLAIN_FAKE, 115],
            [self::NO_PLAIN_FAKE, 128],
            [self::NO_PLAIN_FAKE, 137],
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
            [self::PLAIN_FAKE_FIRST, 66],
        ]);
    }

    public function testReportsAFakeRightBeforeTheAssertionWhichEmptiesTheRecord(): void
    {
        $this->analyse([self::FIXTURES . 'EmptiedRecord.php'], [
            [self::EMPTIED_RECORD, 12],
            [self::EMPTIED_RECORD, 21],
            [self::EMPTIED_RECORD, 28],
            [self::EMPTIED_RECORD, 36],
        ]);
    }

    public function testLeavesAFakeOutThatMayNotRun(): void
    {
        $this->analyse([self::FIXTURES . 'FakeThatMayNotRun.php'], [
            [self::NO_PLAIN_FAKE, 16],
            [self::NO_PLAIN_FAKE, 27],
            [self::NO_PLAIN_FAKE, 38],
            [self::NO_PLAIN_FAKE, 48],
            [self::NO_PLAIN_FAKE, 59],
            [self::NO_PLAIN_FAKE, 68],
            [self::NO_PLAIN_FAKE, 77],
            [self::NO_PLAIN_FAKE, 86],
            [self::NO_PLAIN_FAKE, 93],
            [self::NO_PLAIN_FAKE, 103],
            [self::NO_PLAIN_FAKE, 110],
            [self::NO_PLAIN_FAKE, 117],
            [self::NO_PLAIN_FAKE, 125],
        ]);
    }

    protected function getRule(): Rule
    {
        return new ForbidBlindAssertNothingSentRule;
    }
}
