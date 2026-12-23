<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

trait DeclaresFillable
{
    protected $fillable = ['name'];
}
