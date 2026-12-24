<?php

declare(strict_types = 1);

namespace App\Services\PreviousChain;

use App\Exceptions\PreviousChain\ClientFailedException;
use App\Exceptions\PreviousChain\ContextException;
use App\Exceptions\PreviousChain\NotAnException;
use App\Exceptions\PreviousChain\ReorderedException;
use App\Exceptions\PreviousChain\ThreeFieldException;
use Throwable;

/**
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

    public function keyedSpread(Throwable $caught): never
    {
        throw new ClientFailedException(...['message' => 'failed', 'previous' => $caught]);
    }

    public function spreadAfterAConstantSpread(Throwable $caught): never
    {
        throw new ClientFailedException(...['failed'], ...[0, $caught]);
    }

    public function namedAfterASpread(Throwable $caught): never
    {
        throw new ClientFailedException(...['failed'], previous: $caught);
    }

    /**
     * @param list<string|Throwable> $arguments
     */
    public function spreadOfAList(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    /**
     * @param array<mixed> $arguments
     */
    public function spreadOfAnUntypedArray(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    public function spreadWithANullPrevious(): never
    {
        throw new ClientFailedException(...['failed', 0, null]);
    }

    public function spreadEndingBeforePrevious(): never
    {
        throw new ClientFailedException(...['failed', 0]);
    }

    /**
     * @param list<string> $arguments
     */
    public function spreadOfStrings(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    public function namedBesidePrevious(Throwable $caught): never
    {
        throw new ContextException('failed', context: $caught);
    }

    /**
     * @param array{0: string, 1?: int} $first
     */
    public function spreadAfterAnArrayOfVaryingLength(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...[$caught]);
    }

    /**
     * @param array{string, int} $first
     */
    public function spreadAfterAFixedLengthArray(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...[$caught]);
    }

    /**
     * @param array{2: Throwable, 0: string, 1: int} $arguments
     */
    public function spreadOfAShapeInNoKnownOrder(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    /**
     * @param list<string> $first
     */
    public function spreadAfterAList(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...[$caught]);
    }

    /**
     * @param array{string, ...<int, Throwable>} $arguments
     */
    public function spreadOfAnUnsealedShape(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    /**
     * @param array{0: string, 1?: int} $first
     */
    public function spreadOfVaryingLengthThenAString(array $first): never
    {
        throw new ClientFailedException(...$first, ...['failed']);
    }

    /**
     * @param array{string}|array{string, int, null} $first
     */
    public function spreadAfterLengthsThatSkipPrevious(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...[$caught]);
    }

    public function spreadWithAnIntegerKey(Throwable $caught): never
    {
        throw new ClientFailedException(...[2 => $caught]);
    }

    public function spreadAfterPreviousIsFilled(Throwable $caught): never
    {
        throw new ClientFailedException(...['failed', 0, null], ...[$caught]);
    }

    /**
     * @param list<Throwable> $more
     */
    public function listAfterPreviousIsFilled(array $more): never
    {
        throw new ClientFailedException(...['failed', 0, null], ...$more);
    }

    /**
     * @param list<string>    $first
     * @param list<Throwable> $more
     */
    public function listAfterAShapeThatFillsPrevious(array $first, array $more): never
    {
        throw new ClientFailedException(...$first, ...['failed', 0, null], ...$more);
    }

    /**
     * @param array{0: string, 1?: int, 2?: int} $first
     */
    public function spreadAfterTwoOptionalKeys(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...[$caught]);
    }

    public function stringKeysAreNotPositions(Throwable $caught): never
    {
        throw new ContextException(...['failed', 'context' => $caught]);
    }

    /**
     * @param array{string, int, null, ...<int, Throwable>} $arguments
     */
    public function unsealedShapeWithANullPrevious(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    /**
     * @param array{string, int, Throwable, ...<int, string>} $arguments
     */
    public function unsealedShapeWithAListedThrowable(array $arguments): never
    {
        throw new ClientFailedException(...$arguments);
    }

    /**
     * @param array{string, ...<int, string>} $first
     */
    public function spreadAfterAnUnsealedShape(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...[$caught]);
    }

    /**
     * @param list<string>                       $first
     * @param array{string, ...<int, Throwable>} $rest
     */
    public function unsealedShapeAfterAList(array $first, array $rest): never
    {
        throw new ClientFailedException(...$first, ...$rest);
    }

    /**
     * @param list<string> $first
     */
    public function spreadAfterAListAndAShape(array $first, Throwable $caught): never
    {
        throw new ClientFailedException(...$first, ...['failed'], ...[$caught]);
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
