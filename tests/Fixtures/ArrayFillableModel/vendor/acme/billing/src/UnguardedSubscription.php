<?php

declare(strict_types = 1);

namespace Acme\Billing;

use Illuminate\Database\Eloquent\Model;

class UnguardedSubscription extends Model
{
    protected $guarded = [];
}
