<?php

declare(strict_types = 1);

namespace App\Actions\Pwr0004Guards;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

final readonly class Pwr0004GuardOnAModelPropertysConnection
{
    public function __construct(
        private Pwr0004Record $sequenceModel,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->sequenceModel->getConnection()->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAnEloquentModelsConnection
{
    public function __construct(
        private Pwr0004EloquentRecord $sequenceModel,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->sequenceModel->getConnection()->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAParametersConnection
{
    public function execute(Pwr0004Record $record, object $b): void
    {
        if ($record->getConnection()->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $record->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnTheConnection
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->TransactionLevel() === 0) {
            $reason = 'Runs inside the caller\'s transaction.';

            throw new RuntimeException($reason);
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardAfterTheFirstWrite
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        $a->save();

        if ($this->connection->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $b->save();
    }
}

final readonly class Pwr0004GuardThatReturns
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 0) {
            return;
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardThatOnlyLogs
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 0) {
            error_log('Runs outside a transaction.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardThatThrowsBeforeItsLastStatement
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 0) {
            if ($a instanceof Pwr0004Record) {
                throw new RuntimeException('Runs inside the caller\'s transaction.');
            }

            return;
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardBelowOne
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() < 1) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardInsideATransaction
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() !== 0) {
            throw new RuntimeException('Opens its own transaction.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardAtLevelOne
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 1) {
            throw new RuntimeException('Nested transactions are not supported.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAnotherCount
{
    public function execute(Pwr0004Record $record, object $b): void
    {
        if ($record->pendingCount() === 0) {
            throw new RuntimeException('Nothing to do.');
        }

        $record->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAnUnrelatedReceiver
{
    public function __construct(
        private Pwr0004PendingWork $pendingWork,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->pendingWork->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $a->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAnUndeclaredMethod
{
    public function execute(Pwr0004Record $record, object $b): void
    {
        if ($record->connection()->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $record->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAnUntypedParameter
{
    public function execute($connection, object $b): void
    {
        if ($connection->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $connection->save();
        $b->save();
    }
}

final readonly class Pwr0004GuardOnAnUntypedParameterBesideAConnection
{
    public function execute(ConnectionInterface $connection, $other): void
    {
        if ($other->transactionLevel() === 0) {
            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $connection->table('a')->insert([]);
        $other->save();
    }
}

final readonly class Pwr0004GuardThatWritesBeforeItThrows
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 0) {
            $a->save();

            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $b->save();
    }
}

final readonly class Pwr0004GuardThatWritesInAClosure
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 0) {
            $this->connection->afterCommit(static fn() => $a->save());

            throw new RuntimeException('Runs inside the caller\'s transaction.');
        }

        $b->save();
    }
}

final readonly class Pwr0004GuardThatNamesItsCallerFirst
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->transactionLevel() === 0) {
            $caller = self::class;

            throw new RuntimeException($caller . ' runs inside the caller\'s transaction.');
        }

        $a->save();
        $b->save();
    }
}

/**
 * Runs inside the caller's transaction.
 */
final readonly class Pwr0004TransactionClaimedInTheDocblock
{
    public function execute(object $a, object $b): void
    {
        $a->save();
        $b->save();
    }
}

final class Pwr0004Record
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function getConnection(): ConnectionInterface
    {
        return $this->connection;
    }

    public function pendingCount(): int
    {
        return 0;
    }

    public function save(): bool
    {
        return true;
    }
}

final class Pwr0004PendingWork
{
    public function transactionLevel(): int
    {
        return 1;
    }
}

final class Pwr0004EloquentRecord extends Model {}
