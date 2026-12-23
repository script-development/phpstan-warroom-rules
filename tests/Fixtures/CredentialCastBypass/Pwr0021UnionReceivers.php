<?php

declare(strict_types = 1);

namespace App\Actions\CredentialCastBypass;

use App\Models\CredentialCastBypass\Article;
use App\Models\CredentialCastBypass\Pwr0021Household;
use App\Models\CredentialCastBypass\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Pwr0021UnionReceivers
{
    public function builderOrRelation(bool $flag, Pwr0021Household $household): void
    {
        $query = $flag ? User::query() : $household->members();

        $query->update(['password' => 'raw']);
    }

    /**
     * @param Builder<Article>|HasMany<User, Pwr0021Household> $query
     */
    public function castlessBuilderOrCredentialRelation(Builder|HasMany $query): void
    {
        $query->update(['password' => 'raw']);
    }

    public function modelOrBuilder(bool $flag, User $user): void
    {
        $query = $flag ? $user : User::query();

        $query->update(['password' => 'raw']);
    }

    public function modelOrBuilderOnAVerbThatBypassesBoth(bool $flag, User $user): void
    {
        $query = $flag ? $user : User::query();

        $query->increment('login_count', 1, ['password' => 'raw']);
    }

    public function castlessBuilderOrCastlessRelation(bool $flag, Pwr0021Household $household): void
    {
        $query = $flag ? Article::query() : $household->articles();

        $query->update(['password' => 'raw']);
    }
}
