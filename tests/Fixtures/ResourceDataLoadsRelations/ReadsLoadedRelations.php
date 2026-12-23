<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\LoadsInvoice;
use App\Support\LoadsSettingsLoader;

final class ReadsLoadedRelations extends ResourceData
{
    public function __construct(
        private LoadsInvoice $invoice,
        private LoadsSettingsLoader $settings,
    ) {
        parent::__construct();
    }

    public function read(): string
    {
        if (!$this->invoice->relationLoaded('client')) {
            return '';
        }

        $this->invoice->loadDefaults();

        return $this->invoice->client->getKey() . $this->settings->load('currency');
    }
}
