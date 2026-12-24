<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceActionTransactionsRule;

/**
 * @extends RuleTestCase<EnforceActionTransactionsRule>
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

    public function testReadsAClassNameRegardlessOfCase(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/CaseFolding/Names/Actions.php',
            ],
            [],
        );
    }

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

    public function testAcceptsAnActionThatOpensByRefusingToRunOutsideATransaction(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/Pwr0004TransactionGuards.php'],
            [
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 83],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 101],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 118],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 135],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 156],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 173],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 190],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 203],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 220],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 233],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 246],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 259],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 276],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 294],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 330],
            ],
        );
    }

    /**
     * PWR-0014. The shapes the rule's survivors needed: a property read named
     * like a write, another object's property or a method named like a store,
     * guards that test something other than a declared connection's
     * transactionLevel(), the DB facade's transaction(), and a list with a
     * skipped item.
     */
    public function testReadsOnlyTheShapesItNames(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/ActionTransactions/Pwr0014Shapes.php'],
            [
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 34],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 50],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 67],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 87],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 107],
                ['Action has 2 write operations without a database transaction. Inject ConnectionInterface and wrap writes in $this->connection->transaction().', 123],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new EnforceActionTransactionsRule;
    }
}
