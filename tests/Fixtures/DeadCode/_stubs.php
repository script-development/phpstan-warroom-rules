<?php

declare(strict_types = 1);

// The route surface the route-ability fixtures call. composer.json does not
// require illuminate/routing, so its classes are stubbed here with their real FQCNs.

namespace Illuminate\Routing;

class Route
{
    /**
     * @param array<mixed>|string $models
     */
    public function can(string $ability, array|string $models = []): static
    {
        return $this;
    }

    public function name(string $name): static
    {
        return $this;
    }

    public function defaults(string $key, mixed $value): static
    {
        return $this;
    }
}

class RouteRegistrar
{
    public function get(string $uri, array|string|null $action = null): Route
    {
        return new Route;
    }

    public function post(string $uri, array|string|null $action = null): Route
    {
        return new Route;
    }
}

namespace Illuminate\Broadcasting\Broadcasters;

abstract class Broadcaster
{
    public function channel(string $channel, callable|string $callback): static
    {
        return $this;
    }
}

namespace Symfony\Component\HttpFoundation;

class JsonResponse
{
    public function __construct(mixed $data = null) {}
}

namespace OwenIt\Auditing\Contracts;

interface Auditable {}
