<?php

declare(strict_types = 1);

namespace App\Actions\CredentialCastBypass;

use App\Models\CredentialCastBypass\ResultCacheChild;
use App\Models\CredentialCastBypass\ResultCachePropertyUser;
use App\Models\CredentialCastBypass\ResultCacheTraitUser;
use App\Models\CredentialCastBypass\ResultCacheUser;
use Illuminate\Support\Facades\DB;

final class ResultCacheWrites
{
    public function reset(string $password): void
    {
        ResultCacheUser::query()->where('id', 1)->update(['password' => $password]);
        ResultCachePropertyUser::query()->where('id', 1)->update(['password' => $password]);
        ResultCacheChild::query()->where('id', 1)->update(['password' => $password]);
        ResultCacheTraitUser::query()->where('id', 1)->update(['password' => $password]);
    }

    public function resetUnmapped(string $password): void
    {
        DB::table('result_cache_users')->update(['password' => $password]);
    }
}
