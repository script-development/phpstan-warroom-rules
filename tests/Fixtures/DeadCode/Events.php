<?php

declare(strict_types = 1);

namespace App\Events\DeadCode;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

final class ArticlePublished implements ShouldBroadcast
{
    public function __construct(
        public int $articleId,
        private string $secret,
    ) {}

    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return [];
    }
}

final class ArticleArchived implements ShouldBroadcast
{
    public function __construct(
        public int $articleId,
        public string $title,
    ) {}

    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return [];
    }

    /**
     * @return array<string, int>
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->articleId];
    }
}

final class ArticleViewed
{
    public function __construct(
        public int $articleId,
    ) {}
}

abstract class ArticleEvent
{
    public function __construct(
        public int $articleId,
    ) {}
}

final class ArticleRestored extends ArticleEvent implements ShouldBroadcast
{
    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return [];
    }
}
