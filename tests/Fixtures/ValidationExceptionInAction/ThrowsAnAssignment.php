<?php

declare(strict_types = 1);

namespace App\Actions\Account;

use App\Exceptions\StoredDateOverrideGoneException;
use Illuminate\Validation\ValidationException;

final class ThrowsAnAssignment
{
    private ?ValidationException $last = null;

    public function withNew(object $validator): void
    {
        throw ($this->last = new ValidationException($validator));
    }

    public function withMessages(): void
    {
        throw ($error = StoredDateOverrideGoneException::withMessages(['date' => 'Gone.']));
    }
}
