<?php

declare(strict_types = 1);

use App\Events\DeadCode\ArticleArchived;
use App\Events\DeadCode\ArticlePublished;
use App\Events\DeadCode\ArticleViewed;
use App\Http\Controllers\DeadCode\ArticleController;
use App\Http\Controllers\DeadCode\FeatureArticleController;
use App\Models\DeadCode\Article;
use Illuminate\Support\Facades\Route;

Route::post('articles', [ArticleController::class, 'archive'])->can('publish', Article::class);
Route::post('articles/{article}/archive', [ArticleController::class, 'archive'])->name('archive')->can('archive', 'article');
Route::match(['post', 'put'], 'articles/{article}/draft', [ArticleController::class, 'archive'])->can('restore-draft', ['article', 'project']);
Route::post('articles/{article}/feature', FeatureArticleController::class)->can('feature', 'article');
Route::post('articles/{article}/pin', 'App\Http\Controllers\DeadCode\ArticleController@pin')->can('pin', 'article');
Route::post('articles/{article}/share', [ArticleController::class, 'share'])->can('share', 'article');

new ArticlePublished(1, 'secret');
new ArticleArchived(1, 'title');
new ArticleViewed(1);
