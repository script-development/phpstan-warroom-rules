<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;

final class ClosureReceiverResourceJsonCall
{
    public function show(Closure $factory): JsonResponse
    {
        // A json() call on what a closure returns. The receiver is a function
        // call whose callee is a variable, not a name, so it is not the
        // response() helper and the rule stays silent (PWR-0002).
        return $factory()->json(['x' => 1]);
    }
}
