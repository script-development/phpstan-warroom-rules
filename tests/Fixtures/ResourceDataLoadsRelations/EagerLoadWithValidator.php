<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\LoadsInvoice;

final class EagerLoadWithValidator extends ResourceData
{
    public const array EAGER_LOAD = ['client'];

    public static function fromInvoice(LoadsInvoice $invoice): self
    {
        self::validateRelationsLoaded($invoice);

        return new self(['client' => $invoice->client->getKey()]);
    }
}

final class EmptyEagerLoad extends ResourceData
{
    public const array EAGER_LOAD = [];
}
