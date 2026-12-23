<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Attributes\Guarded;

#[Guarded(['id'])]
trait CarriesGuardedAttribute {}
