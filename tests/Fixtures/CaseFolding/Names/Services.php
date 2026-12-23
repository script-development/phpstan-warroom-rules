<?php

declare(strict_types = 1);

namespace App\Services\CaseFolding\Names;

use App\CredentialDerivedCacheKey\Models\Vault;
use Illuminate\Support\Facades\cache;
use Illuminate\Support\Facades\http;
use Illuminate\Support\Facades\ratelimiter;

final class LowerCaseNamesService
{
    public function fetch(string $url): void
    {
        http::get($url);
    }

    public function stop(): never
    {
        ABORT(404);
    }

    public function stopIf(bool $missing): void
    {
        Abort_If($missing, 404);
    }

    public function cached(Vault $vault): mixed
    {
        return cache::get('vault:' . $vault->api_key);
    }

    public function limited(Vault $vault): void
    {
        ratelimiter::hit('vault:' . $vault->api_key);
    }
}
