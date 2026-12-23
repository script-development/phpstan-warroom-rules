<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Acme\Billing\UnguardedSubscription;

abstract class AppBaseOverVendorGuarded extends UnguardedSubscription
{
    protected $fillable = ['plan'];
}
