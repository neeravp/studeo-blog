<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Http\DefaultBlogActorResolver;
use Studeo\Blog\Services\CommonMarkBlogMarkdownRenderer;
use Studeo\Blog\Services\NullBlogAuthorResolver;
use Studeo\Blog\Support\DenyAllBlogAuthorizer;
use Studeo\Blog\Support\Tables;

it('merges default configuration values and banned words list per D-B05 and D-B06', function (): void {
    $bannedWordsPath = config('blog.moderation.banned_words_file');

    expect(config('blog.table_prefix'))->toBe('blog_')
        ->and(array_keys((array) config('blog.tables')))->toBe(Tables::KEYS)
        ->and(config('blog.reputation'))->toBe([
            'enabled' => true,
            'points' => [
                'post_published' => 50,
                'comment_approved' => 10,
                'like_received' => 5,
                'dislike_received' => -2,
                'like_given' => 1,
            ],
            'daily_cap' => 100,
        ])
        ->and(config('blog.moderation.auto_filter_profanity'))->toBeTrue()
        ->and(config('blog.moderation.banned_keywords'))->toBe([
            'abuse',
            'viagra',
            'casino',
            'free-crypto',
            'scam',
            'warez',
            'porn',
        ])
        ->and(config('blog.moderation.max_links_per_comment'))->toBe(2)
        ->and(config('blog.moderation.flag_threshold_for_quarantine'))->toBe(3)
        ->and(is_string($bannedWordsPath) && file_exists($bannedWordsPath))->toBeTrue()
        ->and((string) file_get_contents((string) $bannedWordsPath))->toContain("abuse\n", "viagra\n", "scam\n")
        ->and(config('blog.guest_access'))->toBe([
            'allow_reading' => true,
            'allow_voting' => false,
            'allow_posting' => false,
        ])
        ->and(config('blog.search'))->toBe([
            'trending_gravity_decay' => 1.5,
            'popular_views_weight' => 0.1,
        ])
        ->and(config('blog.routes'))->toBe([
            'enabled' => false,
            'prefix' => 'api/blog',
            'middleware' => ['api'],
        ])
        ->and(config('blog.screens'))->toBe([
            'prefix' => '/blog',
        ])
        ->and(config('blog.seo'))->toBe([
            'base_url' => null,
            'site_name' => null,
            'brand_name' => null,
            'theme' => null,
            'accent_color' => null,
            'fallback_image_url' => null,
            'twitter_site' => null,
        ])
        ->and(config('blog.images'))->toBe([
            'enabled' => true,
            'preset' => 'image',
            'orphan_ttl_hours' => 24,
        ]);
});

it('registers fail-closed and safe contract defaults via bindIf without overwriting custom bindings', function (): void {
    $freshApp = new Application(dirname(__DIR__, 2));
    $freshApp->instance('config', new Repository);

    (new BlogServiceProvider($freshApp))->register();

    $authorizer = $freshApp->make(BlogAuthorizer::class);
    $authorResolver = $freshApp->make(BlogAuthorContract::class);
    $renderer = $freshApp->make(BlogMarkdownRenderer::class);
    $actorResolver = $freshApp->make(BlogActorResolver::class);

    expect($authorizer)->toBeInstanceOf(DenyAllBlogAuthorizer::class)
        ->and($authorizer->allows(new BlogAuthorizationContext('actor-1', BlogAbility::PostCreate)))->toBeFalse()
        ->and($authorResolver)->toBeInstanceOf(NullBlogAuthorResolver::class)
        ->and($renderer)->toBeInstanceOf(CommonMarkBlogMarkdownRenderer::class)
        ->and($actorResolver)->toBeInstanceOf(DefaultBlogActorResolver::class);

    $customApp = new Application(dirname(__DIR__, 2));
    $customApp->instance('config', new Repository);

    $customAuthorizer = new class implements BlogAuthorizer
    {
        public function allows(BlogAuthorizationContext $context): bool
        {
            return true;
        }
    };
    $customAuthorResolver = new class implements BlogAuthorContract
    {
        public function resolveAuthor(string $authorId): ?BlogAuthorData
        {
            return $authorId === 'missing' ? null : new BlogAuthorData($authorId, 'Custom Author');
        }

        public function resolveAuthors(array $authorIds): array
        {
            return [];
        }
    };
    $customRenderer = new class implements BlogMarkdownRenderer
    {
        public function render(string $markdown): string
        {
            return $markdown;
        }

        public function renderInline(string $markdown): string
        {
            return $markdown;
        }
    };
    $customActorResolver = new class implements BlogActorResolver
    {
        public function resolveActorId(): string
        {
            return 'custom-actor';
        }
    };

    $customApp->instance(BlogAuthorizer::class, $customAuthorizer);
    $customApp->instance(BlogAuthorContract::class, $customAuthorResolver);
    $customApp->instance(BlogMarkdownRenderer::class, $customRenderer);
    $customApp->instance(BlogActorResolver::class, $customActorResolver);

    (new BlogServiceProvider($customApp))->register();

    expect($customApp->make(BlogAuthorizer::class))->toBe($customAuthorizer)
        ->and($customApp->make(BlogAuthorContract::class))->toBe($customAuthorResolver)
        ->and($customApp->make(BlogMarkdownRenderer::class))->toBe($customRenderer)
        ->and($customApp->make(BlogActorResolver::class))->toBe($customActorResolver);
});

it('exposes publish tags and commands while keeping core headless with zero views or routes', function (): void {
    $configPublishes = ServiceProvider::pathsToPublish(BlogServiceProvider::class, 'blog-config');
    $migrationPublishes = ServiceProvider::pathsToPublish(BlogServiceProvider::class, 'blog-migrations');

    $blogRoutes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $uri = $route->uri();

        if (str_starts_with($name, 'blog.') || str_contains($uri, 'blog')) {
            $blogRoutes[] = "{$name}:{$uri}";
        }
    }

    $finder = View::getFinder();
    $hints = $finder instanceof FileViewFinder ? $finder->getHints() : [];

    expect($configPublishes)->toHaveCount(1)
        ->and(array_key_first($configPublishes))->toEndWith('/config/blog.php')
        ->and($migrationPublishes)->not->toBeEmpty()
        ->and(Artisan::all())->toHaveKey('blog:abilities')
        ->and(Artisan::all())->toHaveKey('blog:install')
        ->and($hints)->not->toHaveKey('blog')
        ->and($blogRoutes)->toBe([]);
});
