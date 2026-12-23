<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\ResultCache;

use App\CredentialDerivedCacheKey\Models\ResultCacheVault;
use Illuminate\Contracts\Cache\Repository;

final class ResultCacheBox
{
    public string $label = '';
}

interface ResultCacheBoxMaker
{
    public function make(string $data): ResultCacheBox;
}

final readonly class ResultCacheBoxReads
{
    public function __construct(
        private Repository $cache,
        private ResultCacheBoxMaker $maker,
    ) {}

    public function read(ResultCacheVault $vault): mixed
    {
        return $this->cache->get($this->maker->make($vault->api_key)->label);
    }
}
