<?php

declare(strict_types = 1);

namespace App\Actions\Pwr0014;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reading a property named like a write method is not a write.
 */
final readonly class Pwr0014PropertyNamedLikeAWrite
{
    public function execute(object $options, object $post): void
    {
        if ($options->delete) {
            $post->delete();
        }
    }
}

/**
 * Only `$this`'s properties take their constructor type: another object's property of the same name is unknown.
 */
final readonly class Pwr0014AnotherObjectsPropertyNamedLikeAStore
{
    public function __construct(
        private FilesystemManager $filesystemManager,
    ) {}

    public function execute(object $other, object $a): void
    {
        $other->filesystemManager->delete('a');
        $a->save();
    }
}

/**
 * A method named like a constructor property returns its own type, not the property's.
 */
final readonly class Pwr0014MethodNamedLikeAStore
{
    public function __construct(
        private FilesystemManager $filesystemManager,
    ) {}

    public function execute(object $a): void
    {
        $this->filesystemManager()->disk()->delete('a');
        $a->save();
    }

    private function filesystemManager(): object
    {
        return $this->filesystemManager;
    }
}

/**
 * The guard's receiver is a declared connection: the DB facade is not one.
 */
final readonly class Pwr0014FacadeTransactionLevelGuard
{
    public function execute(object $a, object $b): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Must run inside a transaction.');
        }

        $a->save();
        $b->save();
    }
}

/**
 * A guard calls transactionLevel() by name, not through a variable method name.
 */
final readonly class Pwr0014DynamicGuardMethod
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(string $method, object $a, object $b): void
    {
        if ($this->connection->{$method}() === 0) {
            throw new RuntimeException('Must run inside a transaction.');
        }

        $a->save();
        $b->save();
    }
}

/**
 * Another connection method compared to 0 is not a transaction guard.
 */
final readonly class Pwr0014GuardOnAnotherMethod
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function execute(object $a, object $b): void
    {
        if ($this->connection->affectingStatement('select 1') === 0) {
            throw new RuntimeException('Must run inside a transaction.');
        }

        $a->save();
        $b->save();
    }
}

/**
 * DB::transaction() is not the injected connection's transaction().
 */
final readonly class Pwr0014FacadeTransaction
{
    public function execute(object $a, object $b): void
    {
        DB::transaction(function() use ($a, $b): void {
            $a->save();
            $b->save();
        });
    }
}

/**
 * A destructuring list with a skipped item holds a null among its items.
 */
final readonly class Pwr0014ListWithASkippedItem
{
    /**
     * @param array{object, object} $pair
     */
    public function execute(array $pair): void
    {
        [, $second] = $pair;
        $second->save();
    }
}
