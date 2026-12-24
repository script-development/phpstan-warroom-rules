<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Type;

use PHPStan\Testing\TypeInferenceTestCase;

/**
 * Direct type-inference coverage for ConnectionTransactionReturnTypeExtension.
 *
 * The extension is registered through extension.neon (same config consumers
 * load), so the fixture's assertType() calls are resolved with the extension
 * active.
 *
 * WR-0855 — what unregistering the extension proves depends on the resolved
 * illuminate/database major, so this suite alone does not measure its teeth.
 * Laravel 11/12 annotate ConnectionInterface::transaction() `@return mixed`:
 * there every TransactionCaller assertion fails without the extension. Laravel
 * 13 annotates it `@template TReturn`/`@return TReturn` and satisfies those
 * assertions unaided. The LegacyAnnotatedCaller assertions call through an
 * interface carrying the 11/12 `@return mixed` and therefore discriminate on
 * every major; ConnectionTransactionReturnTypeExtensionAbsentTest is the
 * standing control proving they do, and the CI lowest-Laravel job covers the
 * real upstream annotation.
 */
final class ConnectionTransactionReturnTypeExtensionTest extends TypeInferenceTestCase
{
    /**
     * PWR-0015. The fixture is analysed in the test body, not in a data
     * provider: PHPUnit runs providers before it starts collecting coverage,
     * so an analysis there reaches the extension unseen by the coverage
     * report and by Infection, which then reports killed mutants as escaped.
     * Each assertion's failure message names its fixture line.
     */
    public function testFileAsserts(): void
    {
        $asserts = self::gatherAssertTypes(
            __DIR__ . '/../Fixtures/ConnectionTransactionReturnType/transaction-return-type.php',
        );
        self::assertNotSame([], $asserts);

        foreach ($asserts as $assert) {
            $this->assertFileAsserts(...$assert);
        }
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
        ];
    }
}
