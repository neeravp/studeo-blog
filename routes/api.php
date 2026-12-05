<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Studeo\Blog\Http\Controllers\CategoryController;
use Studeo\Blog\Http\Controllers\CommentController;
use Studeo\Blog\Http\Controllers\DiscoveryController;
use Studeo\Blog\Http\Controllers\ImageController;
use Studeo\Blog\Http\Controllers\InteractionController;
use Studeo\Blog\Http\Controllers\ModerationController;
use Studeo\Blog\Http\Controllers\PostController;
use Studeo\Blog\Http\Controllers\PostStateController;
use Studeo\Blog\Http\Controllers\TagController;
use Studeo\Blog\Http\Middleware\EnsureBlogActorAuthenticated;
use Studeo\Blog\Http\Middleware\EnsureBlogGuestReadAllowed;
use Studeo\Blog\Http\Middleware\EnsureBlogJsonResponse;

$prefix = trim((string) config('blog.routes.prefix', 'api/blog'), '/');
$configuredMiddleware = config('blog.routes.middleware', ['api']);
$baseMiddleware = array_values(array_unique([
    EnsureBlogJsonResponse::class,
    SubstituteBindings::class,
    ...(is_array($configuredMiddleware) ? $configuredMiddleware : [$configuredMiddleware]),
]));

Route::middleware($baseMiddleware)->prefix($prefix)->group(function (): void {
    Route::middleware(EnsureBlogGuestReadAllowed::class)->group(function (): void {
        Route::get('/categories', [CategoryController::class, 'index'])->name('blog.api.categories.index');
        Route::get('/tags', [TagController::class, 'index'])->name('blog.api.tags.index');
        Route::get('/posts', [PostController::class, 'index'])->name('blog.api.posts.index');
        Route::get('/posts/popular', [DiscoveryController::class, 'popular'])->name('blog.api.posts.popular');
        Route::get('/posts/trending', [DiscoveryController::class, 'trending'])->name('blog.api.posts.trending');
        Route::get('/posts/search', [DiscoveryController::class, 'search'])->name('blog.api.posts.search');
        Route::get('/posts/{slug}', [PostController::class, 'show'])->name('blog.api.posts.show');
        Route::get('/posts/{slug}/related', [DiscoveryController::class, 'related'])->name('blog.api.posts.related');
        Route::get('/leaderboard', [DiscoveryController::class, 'leaderboard'])->name('blog.api.leaderboard.index');
    });

    Route::middleware(EnsureBlogActorAuthenticated::class)->group(function (): void {
        Route::post('/categories', [CategoryController::class, 'store'])->name('blog.api.categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('blog.api.categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('blog.api.categories.destroy');
        Route::patch('/categories/{category}/pin', [CategoryController::class, 'pin'])->name('blog.api.categories.pin');
        Route::patch('/categories/{category}/enabled', [CategoryController::class, 'enabled'])->name('blog.api.categories.enabled');

        Route::post('/tags', [TagController::class, 'store'])->name('blog.api.tags.store');
        Route::put('/tags/{tag}', [TagController::class, 'update'])->name('blog.api.tags.update');
        Route::delete('/tags/{tag}', [TagController::class, 'destroy'])->name('blog.api.tags.destroy');

        Route::post('/posts', [PostController::class, 'store'])->name('blog.api.posts.store');
        Route::put('/posts/{post}', [PostController::class, 'update'])->name('blog.api.posts.update');
        Route::delete('/posts/{post}', [PostController::class, 'destroy'])->name('blog.api.posts.destroy');
        Route::patch('/posts/{post}/publish', [PostStateController::class, 'publish'])->name('blog.api.posts.publish');
        Route::patch('/posts/{post}/unpublish', [PostStateController::class, 'unpublish'])->name('blog.api.posts.unpublish');
        Route::patch('/posts/{post}/pin', [PostStateController::class, 'pin'])->name('blog.api.posts.pin');
        Route::patch('/posts/{post}/lock', [PostStateController::class, 'lock'])->name('blog.api.posts.lock');
        Route::patch('/posts/{post}/enabled', [PostStateController::class, 'enabled'])->name('blog.api.posts.enabled');

        Route::post('/comments', [CommentController::class, 'store'])->name('blog.api.comments.store');
        Route::put('/comments/{comment}', [CommentController::class, 'update'])->whereNumber('comment')->name('blog.api.comments.update');
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->whereNumber('comment')->name('blog.api.comments.destroy');

        Route::post('/reactions', [InteractionController::class, 'toggleReaction'])->name('blog.api.reactions.toggle');
        Route::post('/flags', [InteractionController::class, 'storeFlag'])->name('blog.api.flags.store');

        Route::get('/moderation/queue', [ModerationController::class, 'queue'])->name('blog.api.moderation.queue');
        Route::patch('/moderation/{type}/{id}', [ModerationController::class, 'moderate'])->whereNumber('id')->name('blog.api.moderation.moderate');
        Route::get('/suspensions', [ModerationController::class, 'suspensions'])->name('blog.api.suspensions.index');
        Route::post('/suspensions', [ModerationController::class, 'suspend'])->name('blog.api.suspensions.store');
        Route::delete('/suspensions/{userId}', [ModerationController::class, 'unsuspend'])->name('blog.api.suspensions.destroy');

        Route::post('/images', [ImageController::class, 'store'])->name('blog.api.images.store');

        Route::get('/me/posts', [DiscoveryController::class, 'posts'])->name('blog.api.me.posts');
        Route::get('/me/bookmarks', [DiscoveryController::class, 'bookmarks'])->name('blog.api.me.bookmarks');
        Route::get('/me/reputation', [DiscoveryController::class, 'reputation'])->name('blog.api.me.reputation');
    });
});
