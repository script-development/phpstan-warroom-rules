<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\LoadsInvoice;
use App\Support\LoadsSettingsLoader;
use Illuminate\Database\Eloquent\Collection;
use stdClass;

final class LoadsThroughAUnion extends ResourceData
{
    public function unions(
        Collection|LoadsInvoice $either,
        LoadsInvoice|stdClass $modelOrNot,
        LoadsSettingsLoader|stdClass $neither,
        object $anything,
    ): void {
        $either->load('client');
        $modelOrNot->load('client');
        $neither->load('currency');
        $anything->load('client');
    }
}
