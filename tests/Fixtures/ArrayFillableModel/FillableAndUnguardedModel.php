<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name'])]
#[Unguarded]
final class FillableAndUnguardedModel extends Model {}
