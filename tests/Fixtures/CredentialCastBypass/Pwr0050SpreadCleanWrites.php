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
}
