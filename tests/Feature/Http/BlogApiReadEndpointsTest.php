<?php

declare(strict_types=1);

use Studeo\Blog\Blog;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogTag;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    Blog::flushState();
    config()->set('blog.routes.enabled', true);
    config()->set('blog.guest_access.allow_reading', true);
    (new BlogServiceProvider(app()))->boot();
});

afterEach(function (): void {
    Blog::flushState();
});

function setBlogApiReader(?string $actorId): void
{
    app()->instance(BlogActorResolver::class, new class($actorId) implements BlogActorResolver
    {
        public function __construct(private readonly ?string $actorId) {}

        public function resolveActorId(): ?string
        {
            return $this->actorId;
        }
    });
}

it('serves all public read endpoints to guests as JSON when allow_reading is true', function (): void {
    $category = BlogCategory::factory()->create(['name' => 'Engineering', 'slug' => 'engineering', 'is_enabled' => true]);
    $disabledCategory = BlogCategory::factory()->disabled()->create(['name' => 'Hidden', 'slug' => 'hidden']);
    $tag = BlogTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);

    $post = BlogPost::factory()->create([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Designing Headless APIs',
        'slug' => 'designing-headless-apis',
        'body' => 'Post **Markdown** body',
        'status' => BlogContentStatus::Active,
    ]);
    $post->tags()->attach($tag->id);

    BlogPost::factory()->create([
        'category_id' => $category->id,
        'author_id' => 'author-2',
        'title' => 'Related Architecture',
        'slug' => 'related-architecture',
        'body' => 'Related body',
        'status' => BlogContentStatus::Active,
    ]);

    BlogPost::factory()->create([
        'category_id' => $disabledCategory->id,
        'author_id' => 'author-3',
        'slug' => 'hidden-post',
        'status' => BlogContentStatus::Active,
    ]);

    BlogPost::factory()->draft()->create([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'slug' => 'draft-post',
    ]);

    BlogPost::factory()->scheduled()->create([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'slug' => 'scheduled-post',
    ]);

    BlogReputationLedger::create([
        'user_id' => 'author-1',
        'points' => 50,
        'action' => 'post_published',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);

    setBlogApiReader(null);

    get('/api/blog/categories', ['Accept' => 'text/html'])
        ->assertOk()
        ->assertHeader('content-type', 'application/json')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'engineering');

    getJson('/api/blog/categories?include_disabled=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    getJson('/api/blog/tags')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'laravel');

    getJson('/api/blog/posts')
        ->assertOk()
        ->assertJsonPath('total', 2);

    getJson('/api/blog/posts/popular')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    getJson('/api/blog/posts/trending')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    getJson('/api/blog/posts/search?q=Markdown')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.slug', 'designing-headless-apis');

    getJson('/api/blog/posts/designing-headless-apis')
        ->assertOk()
        ->assertJsonPath('data.slug', 'designing-headless-apis')
        ->assertJsonPath('data.viewer_vote', null)
        ->assertJsonPath('data.viewer_bookmarked', false);

    getJson('/api/blog/posts/designing-headless-apis/related')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'related-architecture');

    getJson('/api/blog/leaderboard')
        ->assertOk()
        ->assertJsonPath('data.0.user_id', 'author-1');

    getJson('/api/blog/posts/hidden-post')->assertNotFound();
    getJson('/api/blog/posts/draft-post')->assertNotFound();
    getJson('/api/blog/posts/scheduled-post')->assertNotFound();
    getJson('/api/blog/posts/hidden-post/related')->assertNotFound();
});

it('blocks guest reads with 401 JSON when allow_reading is false while allowing authenticated actors', function (): void {
    config()->set('blog.guest_access.allow_reading', false);

    $category = BlogCategory::factory()->create(['slug' => 'general']);
    BlogPost::factory()->create([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'slug' => 'private-post',
        'status' => BlogContentStatus::Active,
    ]);

    setBlogApiReader(null);

    foreach ([
        '/api/blog/categories',
        '/api/blog/tags',
        '/api/blog/posts',
        '/api/blog/posts/popular',
        '/api/blog/posts/trending',
        '/api/blog/posts/search?q=private',
        '/api/blog/posts/private-post',
        '/api/blog/posts/private-post/related',
        '/api/blog/leaderboard',
    ] as $uri) {
        get($uri, ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertHeader('content-type', 'application/json');
    }

    setBlogApiReader('viewer-1');

    getJson('/api/blog/posts/private-post')
        ->assertOk()
        ->assertJsonPath('data.slug', 'private-post');
});

it('allows include_disabled categories only when actor is authorized', function (): void {
    BlogCategory::factory()->create(['slug' => 'enabled-cat', 'is_enabled' => true]);
    BlogCategory::factory()->disabled()->create(['slug' => 'disabled-cat']);

    setBlogApiReader('user-1');

    app()->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class implements BlogAuthorizer
    {
        public function allows(BlogAuthorizationContext $context): bool
        {
            return false;
        }
    });

    getJson('/api/blog/categories?include_disabled=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    app()->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class implements BlogAuthorizer
    {
        public function allows(BlogAuthorizationContext $context): bool
        {
            return $context->ability === BlogAbility::CategoryEnable;
        }
    });

    getJson('/api/blog/categories?include_disabled=1')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});
