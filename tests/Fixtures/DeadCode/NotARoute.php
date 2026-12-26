<?php

declare(strict_types = 1);

namespace App\Support\DeadCode;

use Illuminate\Routing\Route;

final class Gatekeeper
{
    public function can(string $ability, string $model): bool
    {
        return true;
    }
}

final class RouteFactory
{
    public static function make(): Route
    {
        return new Route;
    }

    public static function ability(): string
    {
        return 'rename' . random_int(0, 1);
    }
}
