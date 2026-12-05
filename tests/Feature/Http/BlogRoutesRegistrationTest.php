<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Studeo\Blog\Blog;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Contracts\BlogActorResolver;

afterEach(function (): void {
    Blog::flushState();
});

it('registers zero routes by default when blog.routes.enabled is false', function (): void {
    expect(config('blog.routes.enabled'))->toBeFalse()
        ->and(app('router')->getRoutes()->getRoutes())->toBeEmpty();
});

it('registers opt-in JSON API routes under configured prefix when enabled', function (): void {
    Blog::flushState();
    config()->set('blog.routes.enabled', true);
    config()->set('blog.routes.prefix', 'v1/editorial');

    (new BlogServiceProvider(app()))->boot();

    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'blog.api.'));

    expect($routes)->not->toBeEmpty()
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'blog.api.posts.index')?->uri())
        ->toBe('v1/editorial/posts')
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'blog.api.posts.popular')?->uri())
        ->toBe('v1/editorial/posts/popular')
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'blog.api.posts.publish')?->uri())
        ->toBe('v1/editorial/posts/{post}/publish')
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'blog.api.me.posts')?->uri())
        ->toBe('v1/editorial/me/posts')
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'blog.api.categories.store')?->uri())
        ->toBe('v1/editorial/categories');
});

it('honors Blog::ignoreRoutes() before boot and rejects late ignoreRoutes() calls', function (): void {
    Blog::flushState();
    config()->set('blog.routes.enabled', true);

    Blog::ignoreRoutes();
    (new BlogServiceProvider(app()))->boot();

    expect(Blog::routesAreIgnored())->toBeTrue()
        ->and(app('router')->getRoutes()->getRoutes())->toBeEmpty();

    expect(fn () => Blog::ignoreRoutes())->toThrow(LogicException::class);
});

it('rejects non-boolean blog.routes.enabled configuration', function (): void {
    Blog::flushState();
    config()->set('blog.routes.enabled', 'yes');

    expect(fn () => (new BlogServiceProvider(app()))->boot())->toThrow(InvalidArgumentException::class);
});

it('resolves opaque scalar actor IDs via DefaultBlogActorResolver without importing host user models', function (): void {
    $resolver = app(BlogActorResolver::class);

    expect($resolver->resolveActorId())->toBeNull();

    $request = Request::create('/api/blog/posts', 'GET');
    app()->instance('request', $request);

    $request->setUserResolver(fn (): Authenticatable => new class implements Authenticatable
    {
        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): mixed
        {
            return '01JQ8USER00000000000000001';
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getRememberToken(): ?string
        {
            return null;
        }

        public function setRememberToken($value): void {}

        public function getRememberTokenName(): string
        {
            return '';
        }
    });

    expect($resolver->resolveActorId())->toBe('01JQ8USER00000000000000001');
});
