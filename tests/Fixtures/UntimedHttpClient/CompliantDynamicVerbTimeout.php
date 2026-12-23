<?php

declare(strict_types = 1);

namespace App\Services\Untimed;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

final readonly class CompliantDynamicVerbTimeout
{
    public function __construct(
        private Factory $http,
    ) {}

    /**
     * @param 'get'|'Send'         $either
     * @param array<string, mixed> $data
     */
    public function fetch(string $method, string $either, string $url, array $data, string $token): void
    {
        $this->http->timeout(60)->{$method}($url, $data);
        Http::withToken($token)->timeout(5)->{$method}($url);
        // The verb may be send(), whose own options carry the timeout.
        $this->http->withToken($token)->{$method}('GET', $url, ['timeout' => 5]);
        $this->http->withToken($token)->{$either}('GET', $url, ['timeout' => 5]);
    }
}
