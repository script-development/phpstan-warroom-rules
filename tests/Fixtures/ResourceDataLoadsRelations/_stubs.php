<?php

declare(strict_types = 1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property LoadsClient $client
 */
final class LoadsInvoice extends Model
{
    public function loadDefaults(): self
    {
        return $this;
    }
}

final class LoadsClient extends Model {}

namespace App\Support;

final class LoadsSettingsLoader
{
    public function load(string $key): string
    {
        return $key;
    }
}

namespace App\Http\Resources\Custom;

use App\Models\LoadsInvoice;

abstract class LoadsCustomBase
{
    public function __construct(
        protected LoadsInvoice $invoice,
    ) {}

    protected function prepare(): void
    {
        $this->invoice->load('client');
    }
}
