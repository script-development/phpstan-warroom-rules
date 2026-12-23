<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $api_key
 */
class ResultCacheTraitVault extends Model
{
    use ResultCacheVaultCasts;
}
