<?php

declare(strict_types = 1);

namespace App\Services\PreviousChain;

use App\Exceptions\PreviousChain\ClientFailedException;
use App\Exceptions\PreviousChain\NotAnException;
use App\Exceptions\PreviousChain\ReorderedException;
use App\Exceptions\PreviousChain\ThreeFieldException;
use Throwable;

/**
 * Wraps an API that returns personal data.
 *
 * @no-previous-chain
 */
class MarkedClient
{
    public function thirdPositional(Throwable $caught): never
    {
        throw new ClientFailedException('failed', 0, $caught);
    }

    public function namedPrevious(Throwable $caught): never
    {
        throw new ClientFailedException(message: 'failed', previous: $caught);
    }

    public function constructedThenThrown(Throwable $caught): never
    {
        $failure = new ClientFailedException('failed', 0, $caught);

        throw $failure;
    }

    public function maybeNull(?Throwable $caught): never
    {
        throw new ClientFailedException('failed', 0, $caught);
    }

    public function insideAClosure(Throwable $caught): callable
    {
        return static fn(): ClientFailedException => new ClientFailedException('failed', 0, $caught);
    }

    public function previousIsSecond(Throwable $caught): never
    {
        throw new ReorderedException(7, $caught);
    }

    public function namedPreviousNull(): never
    {
        throw new ClientFailedException(message: 'failed', previous: null);
    }

    public function literalNullThird(): never
    {
        throw new ClientFailedException('failed', 0, null);
    }

    public function noPrevious(): never
    {
        throw new ClientFailedException('failed');
    }

    public function thirdIsNotPrevious(): never
    {
        throw new ThreeFieldException('a', 'b', 'c');
    }

    public function notAThrowable(Throwable $caught): NotAnException
    {
        return new NotAnException('failed', 0, $caught);
    }

    /**
     * @param array{string, int, Throwable} $arguments
     */
    public function spreadsItsArguments(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    public function rethrows(Throwable $caught): never
    {
        throw $caught;
    }
}

final class UnmarkedClient
{
    public function thirdPositional(Throwable $caught): never
    {
        throw new ClientFailedException('failed', 0, $caught);
    }
}

final class SubclassOfAMarkedClient extends MarkedClient
{
    public function chainsInItsOwnCode(Throwable $caught): never
    {
        throw new ClientFailedException('failed', 0, $caught);
    }
}

final class MarkedOnAMethodOnly
{
    /**
     * @no-previous-chain
     */
    public function thirdPositional(Throwable $caught): never
    {
        throw new ClientFailedException('failed', 0, $caught);
    }
}

/**
 * Not a marker: @no-previous-chain in prose, and a longer tag below.
 *
 * @no-previous-chained
 */
final class MentionsTheMarker
{
    public function thirdPositional(Throwable $caught): never
    {
        throw new ClientFailedException('failed', 0, $caught);
    }
}
