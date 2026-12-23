<?php

declare(strict_types = 1);

namespace App\ActionsLegacy;

use Countable;
use Illuminate\Validation\ValidationException;

final readonly class LegacyThrowsValidationException
{
    public function execute(object $validator, ValidationException $error, bool $taken): void
    {
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'Taken.']);
        }

        if ($validator instanceof Countable) {
            throw $error;
        }

        throw new ValidationException($validator);
    }
}
