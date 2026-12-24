<?php

declare(strict_types = 1);

namespace App\Models\ArrayFillableModel;

use Acme\Billing\UnguardedSubscription;

final class OwnFillableOverVendorGuarded extends UnguardedSubscription
{
    protected $fillable = ['plan'];
}
