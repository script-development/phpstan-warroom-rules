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
     * @param 'Get'|'Post'         $verb
     * @param 'acceptJson'|'get'   $mixed
     * @param 'get'|'post'         $plain
     * @param array<string, mixed> $data
     */
    public function fetch(string $method, string $verb, string $mixed, string $plain, string $url, array $data, string $token): void
    {
        $this->http->withToken($token)->{$method}($url, $data);
        Http::withToken($token)->{$method}($url);
        $this->http->withToken($token)->{$verb}($url);
        $this->http->withToken($token)->{$mixed}($url);
        // Neither verb takes options: the third argument never reaches the request.
        $this->http->withToken($token)->{$plain}($url, [], ['timeout' => 5]);
    }
}
