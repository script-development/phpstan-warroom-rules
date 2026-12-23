<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $api_key
 */
class ResultCacheVault extends Model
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
