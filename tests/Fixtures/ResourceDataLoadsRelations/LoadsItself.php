<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\LoadsInvoice;
use Illuminate\Database\Eloquent\Collection;

final class LoadsItself extends ResourceData
{
    public function __construct(
        private ?LoadsInvoice $invoice,
    ) {
        parent::__construct();
    }

    public static function fromInvoice(LoadsInvoice $invoice): self
    {
        $invoice->loadMissing('client');

        return new self($invoice);
    }

    public function counts(): void
    {
        $this->invoice->loadCount('lines');
        $this->invoice->loadSum('lines', 'amount');
        $this->invoice?->LOAD('client');
    }

    public function nested(): void
    {
        $this->invoice->client->load('address');
        (new Collection([$this->invoice]))->load('client');
    }

    public function inAClosure(): callable
    {
        return fn() => $this->invoice->loadMorph('subject', []);
    }

    /**
     * @param 'refresh'|'loadCount' $either
     */
    public function dynamicNames(string $method, string $either): void
    {
        $this->invoice->{'load'}('client');
        $this->invoice->{'Load'}('client');
        $this->invoice->{$either}('lines');
        $this->invoice->{$method}('client');
    }
}
