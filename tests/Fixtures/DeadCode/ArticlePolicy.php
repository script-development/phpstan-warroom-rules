<?php

declare(strict_types = 1);

namespace App\Policies\DeadCode;

final class ArticlePolicy
{
    public function publish(): bool
    {
        return true;
    }

    public function archive(): bool
    {
        return true;
    }

    public function restoreDraft(): bool
    {
        return true;
    }

    public function feature(): bool
    {
        return true;
    }

    public function pin(): bool
    {
        return true;
    }

    public function share(): bool
    {
        return true;
    }

    public function lock(): bool
    {
        return true;
    }

    public function rename(): bool
    {
        return true;
    }

    public function unreached(): bool
    {
        return true;
    }
}
