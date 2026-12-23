<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\LoadsInvoice;

final class LoadsOutsideResources
{
    public function show(LoadsInvoice $invoice): LoadsInvoice
    {
        return $invoice->load('client');
    }
}
