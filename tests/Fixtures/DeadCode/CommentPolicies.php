<?php

declare(strict_types = 1);

namespace App\Models\Policies\DeadCode {
    final class CommentPolicy
    {
        public function hide(): bool
        {
            return true;
        }
    }
}

namespace App\Policies\DeadCode {
    final class CommentPolicy
    {
        public function hide(): bool
        {
            return true;
        }
    }
}
