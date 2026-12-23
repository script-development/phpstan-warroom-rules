<?php

declare(strict_types = 1);

namespace App\Actions\Account;

use Illuminate\Validation\ValidationException;

final readonly class ThrowsNewValidationException
{
    public function execute(object $validator, bool $invalid): void
    {
        if ($invalid) {
            throw new ValidationException($validator);
        }
    }
}
