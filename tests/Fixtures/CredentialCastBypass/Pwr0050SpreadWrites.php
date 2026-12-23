<?php

declare(strict_types = 1);

namespace App\Actions\CredentialCastBypass;

use App\Models\CredentialCastBypass\User;

final class Pwr0050SpreadWrites
{
    public function listSpread(): void
    {
        User::query()->where('id', 1)->update(...[['password' => 'plaintext']]);
    }

    public function namedSpread(): void
    {
        User::query()->where('id', 1)->update(...['values' => ['password' => 'plaintext']]);
    }

    /**
     * @param list<array{password: string}> $payload
     */
    public function variableListSpread(array $payload): void
    {
        User::query()->where('id', 1)->update(...$payload);
    }

    public function insertRowsSpread(): void
    {
        User::query()->insert(...[[['password' => 'plaintext']]]);
    }

    public function wholeArgumentListSpread(): void
    {
        User::query()->where('id', 1)->increment(...['votes', 1, ['password' => 'plaintext']]);
    }

    public function renumberedSpread(): void
    {
        User::query()->where('id', 1)->increment(...[5 => 'votes', 9 => 1, 7 => ['password' => 'plaintext']]);
    }

    public function spreadAfterPositionals(): void
    {
        User::query()->where('id', 1)->increment('votes', 1, ...[['password' => 'plaintext']]);
    }

    public function namedSpreadAfterPositional(): void
    {
        User::query()->where('id', 1)->increment('votes', ...['extra' => ['password' => 'plaintext']]);
    }

    /**
     * @param array<string, array{password: string}> $named
     */
    public function variableNamedSpread(array $named): void
    {
        User::query()->where('id', 1)->update(...$named);
    }

    /**
     * @param list<array{password: string}> $extras
     */
    public function variableSpreadReachingTheExtraSlot(array $extras): void
    {
        User::query()->where('id', 1)->incrementEach(['votes' => 1], ...$extras);
    }

    /**
     * @param list<array{password: string}> $optional
     */
    public function spreadAfterAnUnknownLengthSpread(array $optional): void
    {
        User::query()->where('id', 1)->increment(...['votes'], ...$optional);
    }

    /**
     * @param array{0: string, 1: int, 2?: int, 3: array{password: string}} $arguments
     */
    public function spreadWithAnOptionalElement(array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$arguments);
    }

    /**
     * @param array{string}|array{int, int} $head
     */
    public function spreadAfterASpreadOfEitherLength(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param list<string> $head
     */
    public function spreadAfterAVariableSpread(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    public function spreadAfterASpreadOfTwo(): void
    {
        User::query()->where('id', 1)->increment(...['votes', 1], ...[['password' => 'plaintext']]);
    }

    /**
     * @param array{0: string, 1?: int} $head
     */
    public function spreadAfterASpreadWithAnOptionalElement(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    public function spreadsAfterAPositional(): void
    {
        User::query()->where('id', 1)->increment('votes', ...[1], ...[['password' => 'plaintext']]);
    }

    public function namedPayloadAfterAnotherNamedArgument(): void
    {
        User::query()->where('id', 1)->increment('votes', amount: 1, extra: ['password' => 'plaintext']);
    }

    public function spreadWhoseKeyOrderIsForgotten(bool $reordered): void
    {
        $arguments = $reordered ? [2 => ['password' => 'plaintext'], 0 => 'votes', 1 => 1] : [0 => 'votes', 1 => 1, 2 => ['password' => 'plaintext']];

        User::query()->where('id', 1)->increment(...$arguments);
    }

    /**
     * @param array{string, ...<int, array{password: string}>} $arguments
     */
    public function unsealedTailReachingThePayloadSlot(array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$arguments);
    }

    /**
     * @param array{string, ...<int, string>} $head
     */
    public function spreadAfterAnUnsealedSpread(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param list<string>                                          $head
     * @param array{string, int, ...<int, array{password: string}>} $arguments
     */
    public function unsealedSpreadAfterAVariableSpread(array $head, array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$head, ...$arguments);
    }

    /**
     * @param list<string> $head
     */
    public function twoSpreadsAfterAVariableSpread(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...['votes', 1], ...[['password' => 'plaintext']]);
    }

    /**
     * @param array{0: string, 1: int, 2?: int} $head
     */
    public function spreadAfterASpreadWhoseShorterLengthLands(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param list<string> $head
     */
    public function credentialFirstInASpreadAfterAVariableSpread(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext'], 'votes']);
    }

    /**
     * @param array{}|array{string, ...<int, string>} $head
     * @param list<string>                            $middle
     */
    public function variableSpreadAfterAnExactAndAnOpenStart(array $head, array $middle): void
    {
        User::query()->where('id', 1)->increment(...$head, ...$middle, ...['votes', 1, ['password' => 'plaintext']]);
    }

    /**
     * @param list<string> $head
     */
    public function unorderedSpreadAfterAVariableSpread(array $head, bool $reordered): void
    {
        $arguments = $reordered ? [1 => 'votes', 0 => ['password' => 'plaintext']] : [0 => ['password' => 'plaintext'], 1 => 'votes'];

        User::query()->where('id', 1)->increment(...$head, ...$arguments);
    }

    /**
     * @param array<int|'amount'|'column', array{password: string}> $arguments
     */
    public function variableSpreadOfIntegerOrNonPayloadKeys(array $arguments): void
    {
        User::query()->where('id', 1)->increment('votes', 1, ...$arguments);
    }

    /**
     * @param array<'amount'|'column', int|string> $named
     */
    public function namedPayloadAfterANamedSpread(array $named): void
    {
        User::query()->where('id', 1)->increment(...$named, extra: ['password' => 'plaintext']);
    }
}
