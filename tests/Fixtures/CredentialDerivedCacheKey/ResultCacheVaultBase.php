<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $api_key
 */
abstract class ResultCacheVaultBase extends Model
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
