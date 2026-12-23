<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Illuminate\Database\Eloquent\Model;

final class TraitDeclaringModel extends Model
{
    use CarriesGuardedAttribute;
    use DeclaresFillable;
}
