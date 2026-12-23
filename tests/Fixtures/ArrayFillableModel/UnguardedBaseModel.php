<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Model;

abstract class UnguardedBaseModel extends Model
{
    protected $guarded = [];
}
