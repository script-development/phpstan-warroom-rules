<?php

declare(strict_types = 1);

namespace App\DeadCode {
    final class Tag {}
}

namespace App\DeadCode\Policies {
    final class TagPolicy
    {
        public function merge(): bool
        {
            return true;
        }
    }
}
