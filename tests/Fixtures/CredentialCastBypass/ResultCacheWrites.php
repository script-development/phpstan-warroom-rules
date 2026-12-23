<?php

declare(strict_types = 1);

namespace App\Actions\CredentialCastBypass;

use App\Models\CredentialCastBypass\ResultCacheUser;

final class ResultCacheWrites
{
    public function reset(string $password): void
    {
        ResultCacheUser::query()->where('id', 1)->update(['password' => $password]);
    }
}
