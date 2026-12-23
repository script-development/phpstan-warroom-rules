<?php

declare(strict_types = 1);

namespace App\Http\Resources\Custom;

final class LoadsUnderACustomBase extends LoadsCustomBase
{
    public function build(): void
    {
        $this->invoice->loadMissing('client');
    }
}
