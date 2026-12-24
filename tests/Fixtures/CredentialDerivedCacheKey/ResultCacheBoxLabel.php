<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\ResultCache;

final class ResultCacheBoxLabel
{
    public function rename(ResultCacheBox $box): void
    {
        $box->label = 'renamed';
    }
}
