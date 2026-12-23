<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use App\Exceptions\StoredDateOverrideGoneException;

final readonly class ThrowsSubclass
{
    public function execute(object $validator, int $case): void
    {
        if ($case === 1) {
            throw new StoredDateOverrideGoneException($validator);
        }

        if ($case === 2) {
            throw StoredDateOverrideGoneException::withMessages(['date' => 'Gone.']);
        }

        throw StoredDateOverrideGoneException::forDate($validator);
    }
}
