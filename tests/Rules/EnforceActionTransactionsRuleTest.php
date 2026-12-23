<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceActionTransactionsRule;

/**
 * @extends RuleTestCase<EnforceActionTransactionsRule>
 *
 * NOTE: Coverage is currently a smoke check on the simplest cases. The full
 * matrix (non-database property exclusions, transaction detection in nested
 * closures, write-method coverage across the 18-entry list) lands in the
 * follow-up test-expansion PR — see CHANGELOG.md [Unreleased].
 */
final class EnforceActionTransactionsRuleTest extends RuleTestCase
{
    public function testFlagsActionWithMultipleWritesAndNoTransaction(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/MultipleWritesNoTransaction.php'],
            [
                [
                    'Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().',
                    15,
                ],
            ],
        );
    }

    public function testIgnoresActionWithMultipleWritesInsideTransaction(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/MultipleWritesInsideTransaction.php'],
            [],
        );
    }

    public function testIgnoresActionWithSingleWrite(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/SingleWrite.php'],
            [],
        );
    }

    /**
     * WR-1291. A namespace that only shares the prefix's opening characters is
     * not inside it.
     */
    public function testIgnoresANamespaceThatOnlySharesThePrefixCharacters(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/NamespaceBoundary/ActionsLegacy.php',
            ],
            [],
        );
    }

    /**
     * WR-1291. PHP dispatches method names case-insensitively, so an upper- or
     * mixed-case call is read as its lower-case spelling.
     */
    public function testReadsAMethodNameRegardlessOfCase(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/CaseFolding/Actions.php',
            ],
            [
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 25],
            ],
        );
    }

    /**
     * #112. A write on a store a filesystem or cache manager hands
     * out, or on the cache manager itself, is not a database write.
     */
    public function testIgnoresWritesOnAStoreAManagerHandsOut(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/Pwr0004StoreWrites.php'],
            [
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 32],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 74],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 101],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 114],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 128],
            ],
        );
    }

    /**
     * An Action that runs inside its caller's transaction passes only when
     * execute() opens by throwing outside one.
     */
    public function testAcceptsAnActionThatOpensByRefusingToRunOutsideATransaction(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/Pwr0004TransactionGuards.php'],
            [
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 65],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 83],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 100],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 117],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 138],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 155],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 172],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 185],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 201],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new EnforceActionTransactionsRule;
    }
}
