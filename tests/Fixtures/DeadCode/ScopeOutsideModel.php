<?php

declare(strict_types = 1);

namespace App\Support\DeadCode;

use Illuminate\Database\Eloquent\Attributes\Scope;

final class ScopeOutsideModel
{
    #[Scope]
    public function published(): void {}
}
