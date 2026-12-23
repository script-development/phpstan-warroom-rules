<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use App\Attributes\ArrayFillableModel\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable]
final class OtherFillableAttributeModel extends Model {}
