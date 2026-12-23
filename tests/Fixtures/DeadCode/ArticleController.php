<?php

declare(strict_types = 1);

namespace App\Http\Controllers\DeadCode;

use App\Models\DeadCode\Article;

final class ArticleController
{
    public function archive(?Article $article = null): void {}

    public function pin(Article $article): void {}

    public function share(string $article): void {}
}
