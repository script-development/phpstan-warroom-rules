<?php

declare(strict_types = 1);

namespace App\Actions\Account;

use Illuminate\Validation\ValidationException;

final readonly class ThrowsWithMessages
{
    public function execute(bool $taken): void
    {
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'Taken.']);
        }
    }
}
