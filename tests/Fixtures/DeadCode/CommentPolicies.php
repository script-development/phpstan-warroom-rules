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

namespace App\Models\DeadCode {
    final class Label {}
}

namespace App\Policies\DeadCode {
    final class LabelPolicy
    {
        public function rename(): bool
        {
            return true;
        }
    }

    final class LabelPrinter
    {
        public function __construct(
            private int $copies,
        ) {}

        public function copies(): int
        {
            return $this->copies;
        }
    }
}
