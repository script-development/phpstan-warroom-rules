<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\ResultCache;

use App\CredentialDerivedCacheKey\Models\ResultCacheChildVault;
use App\CredentialDerivedCacheKey\Models\ResultCacheVault;
use Illuminate\Contracts\Cache\Repository;

final readonly class ResultCacheReads
{
    public function __construct(
        private Repository $cache,
    ) {}

    public function read(ResultCacheVault $vault, ResultCacheChildVault $child): void
    {
        $this->cache->get('vault:' . $vault->api_key);
        $this->cache->get('child:' . $child->api_key);
    }
}
