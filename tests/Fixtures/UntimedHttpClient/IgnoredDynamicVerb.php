<?php

declare(strict_types = 1);

namespace App\Services\Untimed;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

final readonly class IgnoredDynamicVerb
{
    public function __construct(
        private Factory $http,
        private LocalRepository $repo,
    ) {}

    /**
     * @param 'acceptJson'|'withToken' $builder
     */
    public function fetch(string $method, string $builder, string $url, PendingRequest $request): void
    {
        $this->repo->{$method}($url);
        // A request built upstream may carry its timeout already.
        $request->{$method}($url);
        // A dynamic name that holds builder names is no send.
        $this->http->{$builder}($url);
    }
}
