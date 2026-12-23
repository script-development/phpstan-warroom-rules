<?php

declare(strict_types = 1);

namespace App\Actions\Account;

use App\Exceptions\InvitationRefusedException;
use Exception;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final readonly class ThrowsAUnion
{
    public function union(InvitationRefusedException|ValidationException $error): void
    {
        throw $error;
    }

    public function domain(InvitationRefusedException $error): void
    {
        throw $error;
    }

    public function runtime(RuntimeException $error): void
    {
        throw $error;
    }

    public function rethrowsABroadCatch(callable $step): void
    {
        try {
            $step();
        } catch (Exception $e) {
            throw $e;
        }
    }
}
