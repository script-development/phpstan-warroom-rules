<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Attributes\Fillable as MassAssignable;
use Illuminate\Database\Eloquent\Model;

#[MassAssignable(['name'])]
final class AliasedAttributeModel extends Model {}
