<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Relations\MorphPivot;

#[Unguarded]
final class UnguardedMorphPivot extends MorphPivot {}
