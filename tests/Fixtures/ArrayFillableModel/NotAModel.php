<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['name'])]
final class NotAModel
{
    private $fillable = ['name'];

    private $guarded = ['id'];
}
