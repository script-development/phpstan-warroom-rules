<?php

declare(strict_types = 1);

namespace App\Http\Controllers\DeadCode;

use App\Models\DeadCode\Article;

final class FeatureArticleController
{
    public function __invoke(Article $article): void {}
}
