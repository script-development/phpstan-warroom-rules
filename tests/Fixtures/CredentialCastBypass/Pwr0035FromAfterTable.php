<?php

declare(strict_types = 1);

namespace App\Actions\CredentialCastBypass;

use Illuminate\Support\Facades\DB;

final class Pwr0035FromAfterTable
{
    public function fromReplacesACredentialTable(): void
    {
        DB::table('users')->from('articles')->update(['password' => 'raw']);
    }

    public function fromPointsAtACredentialTable(): void
    {
        DB::table('articles')->from('users')->where('id', 1)->update(['password' => 'raw']);
    }

    public function fromAloneNamesTheTable(): void
    {
        DB::query()->FROM('users')->update(['password' => 'raw']);
    }

    public function aNonLiteralFromDeclines(string $table): void
    {
        DB::table('users')->from($table)->update(['password' => 'raw']);
    }

    public function aSubqueryReplacesTheTable(): void
    {
        DB::table('users')->fromSub(DB::table('articles'), 'a')->update(['password' => 'raw']);
    }

    public function aRawExpressionReplacesTheTable(): void
    {
        DB::table('users')->fromRaw('users force index (users_email_index)')->update(['password' => 'raw']);
    }
}
