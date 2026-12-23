<?php

declare(strict_types = 1);

namespace App\Services\Untimed;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

final readonly class ViolationDynamicVerbNoTimeout
{
    public function __construct(
        private Factory $http,
    ) {}

    /**
     * @param 'Get'|'post'         $verb
     * @param array<string, mixed> $data
     */
    public function fetch(string $method, string $verb, string $url, array $data, string $token): void
    {
        $this->http->withToken($token)->{$method}($url, $data);
        Http::withToken($token)->{$method}($url);
        $this->http->withToken($token)->{$verb}($url);
    }
}
