<?php

declare(strict_types = 1);

namespace Acme\Billing;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['number'])]
class FillableInvoice extends Model {}
