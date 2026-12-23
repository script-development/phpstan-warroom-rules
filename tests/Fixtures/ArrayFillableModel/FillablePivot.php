<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Relations\Pivot;

final class FillablePivot extends Pivot
{
    protected $fillable = ['role'];
}
