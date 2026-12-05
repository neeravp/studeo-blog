<?php

declare(strict_types=1);

namespace Studeo\Blog;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Studeo\Blog\Console\BlogAbilitiesCommand;
use Studeo\Blog\Console\BlogInstallCommand;
use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Http\DefaultBlogActorResolver;
use Studeo\Blog\Services\CommonMarkBlogMarkdownRenderer;
use Studeo\Blog\Services\NullBlogAuthorResolver;
use Studeo\Blog\Support\DenyAllBlogAuthorizer;

final class BlogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/config/blog.php',
            'blog'
        );

        $this->app->bindIf(BlogAuthorizer::class, DenyAllBlogAuthorizer::class);
        $this->app->bindIf(BlogAuthorContract::class, NullBlogAuthorResolver::class);
        $this->app->bindIf(BlogMarkdownRenderer::class, CommonMarkBlogMarkdownRenderer::class);
        $this->app->bindIf(BlogActorResolver::class, DefaultBlogActorResolver::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(
            __DIR__.'/database/migrations'
        );

        $this->registerRoutes();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            BlogAbilitiesCommand::class,
            BlogInstallCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/config/blog.php' => $this->app->configPath('blog.php'),
        ], 'blog-config');

        $this->publishes([
            __DIR__.'/database/migrations' => $this->app->databasePath('migrations'),
        ], 'blog-migrations');
    }

    private function registerRoutes(): void
    {
        $enabled = config('blog.routes.enabled', false);

        if (! is_bool($enabled)) {
            throw new InvalidArgumentException('Configuration key [blog.routes.enabled] must be true or false.');
        }

        if (! Blog::shouldRegisterRoutes($enabled)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
