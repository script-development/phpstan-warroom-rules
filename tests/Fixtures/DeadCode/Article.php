<?php

declare(strict_types = 1);

namespace App\Models\DeadCode;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Article extends Model
{
    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function published(Builder $query): void {}

    /**
     * @param Builder<self> $query
     */
    protected function unattributed(Builder $query): void {}
}
