<?php

declare(strict_types = 1);

namespace App\Actions\CredentialCastBypass;

use App\Models\CredentialCastBypass\User;

final class Pwr0050SpreadCleanWrites
{
    public function credentialElementPastThePayloadSlot(): void
    {
        User::query()->where('id', 1)->update(...[['name' => 'plain'], ['password' => 'plaintext']]);
    }

    /**
     * @param list<array{password: string}> $rest
     */
    public function variableSpreadAfterEveryPayloadSlot(array $rest): void
    {
        User::query()->where('id', 1)->incrementEach(['votes' => 1], ['name' => 'plain'], ...$rest);
    }

    /**
     * @param array<'column', array{password: string}> $named
     */
    public function variableSpreadThatCannotNameThePayloadSlot(array $named): void
    {
        User::query()->where('id', 1)->increment(...$named);
    }

    public function namedSpreadWithACleanPayload(): void
    {
        User::query()->where('id', 1)->increment(...['column' => 'votes', 'amount' => 1, 'extra' => ['name' => 'plain']]);
    }

    public function spreadAfterASpreadOfKnownLength(): void
    {
        User::query()->where('id', 1)->increment(...['votes'], ...[['password' => 'plaintext']]);
    }

    public function namedModelPathAttributesInTheFifthElement(): void
    {
        User::query()->incrementOrCreate(...['column' => 'votes', 'default' => 1, 'step' => 1, 'extra' => ['name' => 'plain'], 'attributes' => ['password' => 'plaintext']]);
    }

    /**
     * @param array{0: string, 1?: int}|array{0: string, 1: array{password: string}, 2: string} $arguments
     */
    public function credentialElementOnTheAmountSlotOfOneShape(array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$arguments);
    }

    public function modelPathAttributesInAnEarlierPosition(): void
    {
        User::query()->incrementOrCreate(['password' => 'plaintext'], 'votes');
    }

    public function modelPathAttributesNamed(): void
    {
        User::query()->incrementOrCreate(attributes: ['password' => 'plaintext'], column: 'votes');
    }

    /**
     * @param array{}|array{0: string} $head
     */
    public function spreadAfterAnEmptyOrOneElementSpread(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param array{}|array{0: array{email: string}} $head
     */
    public function modelPathAttributesAfterAnEmptyOrOneElementSpread(array $head): void
    {
        User::query()->incrementOrCreate(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param array{string}|array{string, int, string} $head
     */
    public function spreadAfterLengthsThatSkipThePayloadSlot(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param array{string, int, int, ...<int, array{password: string}>} $arguments
     */
    public function unsealedTailPastThePayloadSlot(array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$arguments);
    }

    /**
     * @param list<string> $head
     */
    public function credentialElementPastTheSlotAfterAVariableSpread(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...['votes', 1, 1, ['password' => 'plaintext']]);
    }

    /**
     * @param list<string>                                               $head
     * @param array{string, int, int, ...<int, array{password: string}>} $arguments
     */
    public function unsealedTailPastTheSlotAfterAVariableSpread(array $head, array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$head, ...$arguments);
    }

    /**
     * @param list<string>                  $head
     * @param list<array{password: string}> $tail
     */
    public function variableSpreadMovedPastTheSlot(array $head, array $tail): void
    {
        User::query()->where('id', 1)->increment(...$head, ...['votes', 1, 1], ...$tail);
    }

    /**
     * @param array{string, int, int, ...<int, string>} $head
     */
    public function spreadAfterAnUnsealedSpreadPastTheSlot(array $head): void
    {
        User::query()->where('id', 1)->increment(...$head, ...[['password' => 'plaintext']]);
    }

    /**
     * @param array<'amount'|'column', array{password: string}> $named
     */
    public function variableNamedSpreadThatCannotNameThePayloadSlot(array $named): void
    {
        User::query()->where('id', 1)->increment(...$named);
    }

    /**
     * @param array{string, ...<uppercase-string, array{password: string}>} $arguments
     */
    public function unsealedNamedTailThatCannotNameThePayloadSlot(array $arguments): void
    {
        User::query()->where('id', 1)->increment(...$arguments);
    }
}
