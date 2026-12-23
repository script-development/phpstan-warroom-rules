<?php

declare(strict_types = 1);

namespace Acme\Billing;

use Illuminate\Database\Eloquent\Model;

class TraitGuardedReceipt extends Model
{
    use GuardsNothing;
}
