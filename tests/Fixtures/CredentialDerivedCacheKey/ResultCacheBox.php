<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\ResultCache;

use App\CredentialDerivedCacheKey\Models\ResultCacheVault;
use Illuminate\Contracts\Cache\Repository;

final class ResultCacheBox
{
    public string $label = '';

    public function __construct(
        public string $secret,
    ) {}
}

final readonly class ResultCacheBoxReads
{
    public function __construct(
        private Repository $cache,
    ) {}

    public function read(ResultCacheVault $vault): mixed
    {
        return $this->cache->get(new ResultCacheBox($vault->api_key)->label);
    }
}
