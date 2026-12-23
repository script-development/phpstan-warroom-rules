<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use Illuminate\Validation\ValidationException;

final class OutsideActions
{
    public function after(object $validator, bool $taken): void
    {
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'Taken.']);
        }

        throw new ValidationException($validator);
    }
}
