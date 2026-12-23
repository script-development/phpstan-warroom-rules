<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Exceptions\FieldMessages;
use App\Exceptions\InvitationRefusedException;
use App\Exceptions\StoredDateOverrideGoneException;
use Illuminate\Validation\ValidationException;

final readonly class CompliantDomainException
{
    public function execute(bool $refused): void
    {
        if ($refused) {
            throw new InvitationRefusedException('Already a member.');
        }
    }

    public function translates(callable $step): void
    {
        try {
            $step();
        } catch (ValidationException $e) {
            throw new InvitationRefusedException('Refused.', previous: $e);
        }
    }

    public function namesAnotherClassesFactory(): FieldMessages
    {
        return FieldMessages::withMessages(['email' => 'Taken.']);
    }

    public function callsANamedConstructorWithoutThrowing(object $validator): StoredDateOverrideGoneException
    {
        return StoredDateOverrideGoneException::forDate($validator);
    }

    /**
     * @param class-string<ValidationException> $class
     */
    public function unresolvedStaticCalls(string $class, string $method): void
    {
        $class::withMessages(['email' => 'Taken.']);
        ValidationException::{$method}(['email' => 'Taken.']);
    }
}
