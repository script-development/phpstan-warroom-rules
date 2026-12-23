<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use illuminate\database\eloquent\attributes\GUARDED;
use Illuminate\Database\Eloquent\Model;

#[GUARDED(['id'])]
final class CaseFoldedAttributeModel extends Model {}
