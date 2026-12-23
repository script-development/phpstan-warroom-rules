<?php

declare(strict_types = 1);

// The route surface the route-ability fixtures call. composer.json does not
// require illuminate/routing, so `Route` is stubbed here with its real FQCN.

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
}
