<?php

declare(strict_types = 1);

use App\DeadCode\Tag;
use App\Events\DeadCode\ArticleArchived;
use App\Events\DeadCode\ArticlePublished;
use App\Events\DeadCode\ArticleRestored;
use App\Events\DeadCode\ArticleViewed;
use App\Http\Controllers\DeadCode\ArticleController;
use App\Http\Controllers\DeadCode\FeatureArticleController;
use App\Models\DeadCode\Article;
use App\Models\DeadCode\Comment;
use App\Models\DeadCode\Label;
use App\Policies\DeadCode\LabelPrinter;
use App\Support\DeadCode\Gatekeeper;
use App\Support\DeadCode\RouteFactory;
use Illuminate\Support\Facades\Route;

Route::post('articles', [ArticleController::class, 'archive'])->can('publish', Article::class);
Route::post('articles/{article}/archive', [ArticleController::class, 'archive'])->name('archive')->can('archive', 'article');
Route::match(['post', 'put'], 'articles/{article}/draft', [ArticleController::class, 'archive'])->can('restore-draft', ['article', 'project']);
Route::get('articles/{article}/feature', FeatureArticleController::class)->can('feature', 'article');
Route::post('articles/{article}/pin', 'App\Http\Controllers\DeadCode\ArticleController@pin')->can('pin', 'article');
Route::post('articles/{article}/share', [ArticleController::class, 'share'])->can('share', 'article');
Route::middleware('auth')->post('articles/{article}/lock', [ArticleController::class, 'pin'])->can('lock', 'article');
Route::middleware('auth')->POST('articles/{article}/rename', [ArticleController::class, 'archive'])->CAN('rename', 'article');
Route::post('comments/{comment}/hide', [ArticleController::class, 'archive'])->can('hide', Comment::class);
Route::post('tags/{tag}/merge', [ArticleController::class, 'archive'])->can('merge', Tag::class);

Route::post('articles/{article}/a')->can('unreached', 'article');
Route::post('articles/{article}/b', [ArticleController::class, 'missing'])->can('unreached', 'article');
Route::post('articles/{article}/c', 'App\Http\Controllers\DeadCode\Missing@pin')->can('unreached', 'article');
Route::post('articles/{article}/d', [ArticleController::class, 'archive'])->can('unreached');
Route::post('articles/{post}/g', [ArticleController::class, 'pin'])->can('unreached', 'post');
Route::post('articles/h', [ArticleController::class, 'archive'])->can('unreached', FeatureArticleController::class);
Route::post('articles/i', [ArticleController::class, 'archive'])->defaults('unreached', Article::class);
RouteFactory::make()->can('unreached', 'article');
(new Gatekeeper)->can('unreached', Article::class);
$can = 'can';
Route::post('articles/{article}/e', [ArticleController::class, 'archive'])->{$can}('unreached', 'article');
$name = 'name';
Route::post('articles/{article}/f', [ArticleController::class, 'missing'])->{$name}('f')->can('unreached', 'article');
Route::post('labels/{label}', [ArticleController::class, 'archive'])->can(RouteFactory::ability(), Label::class);

$print = static fn(LabelPrinter $printer): int => $printer->copies();

new ArticlePublished(1, 'secret');
new ArticleArchived(1, 'title');
new ArticleViewed(1);
new ArticleRestored(1);
new class {};
