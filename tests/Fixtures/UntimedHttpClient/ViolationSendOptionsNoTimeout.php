<?php

declare(strict_types = 1);

namespace App\Services\Untimed;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

final readonly class ViolationSendOptionsNoTimeout
{
    public function __construct(
        private Factory $http,
    ) {}

    public function fetch(string $url, string $token): void
    {
        Http::send('GET', $url, ['verify' => false]);
        Http::withToken($token)->send('GET', $url);
        $this->http->withToken($token)->send('POST', $url, ['verify' => false]);
        // post() takes no options: a third argument never reaches the request.
        Http::withToken($token)->post($url, [], ['timeout' => 5]);
        Http::send(options: [], method: 'GET', url: $url);
    }
}
