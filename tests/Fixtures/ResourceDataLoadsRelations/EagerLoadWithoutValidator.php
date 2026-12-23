<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\LoadsInvoice;

final class EagerLoadWithoutValidator extends ResourceData
{
    public const array EAGER_LOAD = ['client'];

    public const array EAGER_LOAD_COUNT = ['lines'];

    public static function fromInvoice(LoadsInvoice $invoice): self
    {
        return new self(['client' => $invoice->client->getKey()]);
    }
}
