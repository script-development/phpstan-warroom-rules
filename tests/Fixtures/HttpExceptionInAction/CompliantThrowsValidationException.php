<?php

declare(strict_types = 1);

namespace App\Actions\Location;

use Illuminate\Validation\ValidationException;

final readonly class CompliantThrowsValidationException
{
    public function execute(object $validator, bool $invalid): void
    {
        // ValidationException is not a Symfony HttpException, so this rule
        // never fires here; ForbidValidationExceptionInActionsRule reports it.
        if ($invalid) {
            throw new ValidationException($validator);
        }
    }
}
