<?php

declare(strict_types = 1);

namespace App\Services\Untimed;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

final readonly class CompliantSendOptionsTimeout
{
    public function __construct(
        private Factory $http,
    ) {}

    public function fetch(string $url, string $token): void
    {
        Http::send('GET', $url, ['timeout' => 5]);
        Http::withToken($token)->send('GET', $url, ['timeout' => 5]);
        $this->http->withToken($token)->send('POST', $url, ['timeout' => 5]);
        Http::send(options: ['timeout' => 5], method: 'GET', url: $url);
    }
}
