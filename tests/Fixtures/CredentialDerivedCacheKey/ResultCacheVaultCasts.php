<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\Models;

trait ResultCacheVaultCasts
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'string',
        ];
    }
}
