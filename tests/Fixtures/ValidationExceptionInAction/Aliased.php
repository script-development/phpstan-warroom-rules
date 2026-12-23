<?php

declare(strict_types = 1);

namespace App\Actions\Account;

use Illuminate\Validation\ValidationException as Invalid;

final readonly class Aliased
{
    public function execute(object $validator, bool $taken): void
    {
        if ($taken) {
            throw Invalid::WITHMESSAGES(['email' => 'Taken.']);
        }

        throw new Invalid($validator);
    }
}
