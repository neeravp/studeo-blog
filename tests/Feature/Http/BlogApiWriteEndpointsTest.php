<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Blog;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Models\BlogUserSuspension;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\json;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function (): void {
    Storage::fake('public');
    Blog::flushState();
    config()->set('blog.routes.enabled', true);
    (new BlogServiceProvider(app()))->boot();
});

afterEach(function (): void {
    Blog::flushState();
});

function actingAsBlogActor(?string $actorId): void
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

function makeBlogApiTestPngUpload(string $name = 'cover.png'): UploadedFile
{
    $image = new Imagick;
    $image->newImage(160, 120, new ImagickPixel('#0f766e'));
    $image->setImageFormat('png');

    return UploadedFile::fake()->createWithContent($name, $image->getImageBlob());
}

it('forbids guests with 401 JSON on all mutating and actor-scoped routes even when allow_voting and allow_posting are true', function (): void {
    config()->set('blog.guest_access.allow_reading', true);
    config()->set('blog.guest_access.allow_voting', true);
    config()->set('blog.guest_access.allow_posting', true);

    $category = BlogCategory::factory()->create(['slug' => 'general']);
    $tag = BlogTag::factory()->create(['slug' => 'php']);
    $post = BlogPost::factory()->create(['category_id' => $category->id, 'author_id' => 'author-1', 'slug' => 'guest-lock-post']);
    $comment = BlogComment::factory()->create(['post_id' => $post->id, 'author_id' => 'author-2', 'status' => BlogContentStatus::Active]);

    actingAsBlogActor(null);

    $requests = [
        ['GET', '/api/blog/me/posts', []],
        ['GET', '/api/blog/me/bookmarks', []],
        ['GET', '/api/blog/me/reputation', []],
        ['GET', '/api/blog/moderation/queue', []],
        ['POST', '/api/blog/categories', ['name' => 'New']],
        ['PUT', "/api/blog/categories/{$category->slug}", ['name' => 'Updated']],
        ['DELETE', "/api/blog/categories/{$category->slug}", []],
        ['PATCH', "/api/blog/categories/{$category->slug}/pin", ['pinned' => true]],
        ['PATCH', "/api/blog/categories/{$category->slug}/enabled", ['enabled' => false]],
        ['POST', '/api/blog/tags', ['name' => 'New Tag']],
        ['PUT', "/api/blog/tags/{$tag->slug}", ['name' => 'Updated Tag']],
        ['DELETE', "/api/blog/tags/{$tag->slug}", []],
        ['POST', '/api/blog/posts', ['category_id' => $category->id, 'title' => 'T', 'body' => 'B']],
        ['PUT', "/api/blog/posts/{$post->slug}", ['category_id' => $category->id, 'title' => 'T', 'body' => 'B']],
        ['DELETE', "/api/blog/posts/{$post->slug}", []],
        ['PATCH', "/api/blog/posts/{$post->slug}/publish", []],
        ['PATCH', "/api/blog/posts/{$post->slug}/unpublish", []],
        ['PATCH', "/api/blog/posts/{$post->slug}/pin", ['pinned' => true]],
        ['PATCH', "/api/blog/posts/{$post->slug}/lock", ['locked' => true]],
        ['PATCH', "/api/blog/posts/{$post->slug}/enabled", ['enabled' => false]],
        ['POST', '/api/blog/comments', ['post_id' => $post->id, 'body' => 'Comment']],
        ['PUT', "/api/blog/comments/{$comment->id}", ['body' => 'Updated']],
        ['DELETE', "/api/blog/comments/{$comment->id}", []],
        ['POST', '/api/blog/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'like']],
        ['POST', '/api/blog/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam']],
        ['PATCH', "/api/blog/moderation/post/{$post->id}", ['status' => 'active']],
        ['GET', '/api/blog/suspensions', []],
        ['POST', '/api/blog/suspensions', ['user_id' => 'author-1', 'reason' => 'abuse']],
        ['DELETE', '/api/blog/suspensions/author-1', []],
        ['POST', '/api/blog/images', []],
    ];

    foreach ($requests as [$method, $uri, $payload]) {
        json($method, $uri, $payload)->assertUnauthorized();
    }

    postJson('/api/blog/posts', [])->assertUnauthorized();
});

it('prevents actor and status spoofing, denies unauthorized actors with 403, and maps validation and BlogException statuses', function (): void {
    $category = BlogCategory::factory()->create(['slug' => 'general']);
    $post = BlogPost::factory()->create(['category_id' => $category->id, 'author_id' => 'actor-1', 'slug' => 'main-post']);

    actingAsBlogActor('actor-1');

    // Spoofed author_id / status ignored.
    $postResponse = postJson('/api/blog/posts', [
        'category_id' => $category->id,
        'author_id' => 'spoofed-actor',
        'title' => 'Created via API',
        'body' => 'Post **body**',
    ])->assertCreated();

    expect($postResponse->json('data.author_id'))->toBe('actor-1')
        ->and($postResponse->json('data.body_html'))->toContain('<strong>body</strong>');

    $commentResponse = postJson('/api/blog/comments', [
        'post_id' => $post->id,
        'author_id' => 'spoofed-actor',
        'status' => 'spam',
        'body' => 'Clean comment',
    ])->assertCreated();

    expect($commentResponse->json('data.author_id'))->toBe('actor-1')
        ->and($commentResponse->json('data.status'))->toBe('active');

    // Validation 422
    postJson('/api/blog/posts', ['category_id' => $category->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'body']);

    // BlogException HTTP status mappings: 422, 404, 409, 403
    postJson('/api/blog/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'like'])
        ->assertUnprocessable(); // SelfReactionNotAllowedException

    postJson('/api/blog/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'bookmark'])
        ->assertOk()
        ->assertJsonPath('data.action', 'added');

    postJson('/api/blog/reactions', ['reactable_type' => 'post', 'reactable_id' => 999999, 'type' => 'like'])
        ->assertNotFound(); // BlogContentNotFoundException

    patchJson('/api/blog/moderation/category/1', ['status' => 'active'])
        ->assertUnprocessable(); // UnsupportedTargetTypeException

    postJson('/api/blog/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam'])
        ->assertCreated();
    postJson('/api/blog/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam'])
        ->assertStatus(409); // DuplicateFlagException

    $post->update(['is_locked' => true]);
    postJson('/api/blog/comments', ['post_id' => $post->id, 'body' => 'Locked comment'])
        ->assertUnprocessable(); // PostLockedException

    // Invalid upload bytes -> BlogImageException (422)
    postJson('/api/blog/images', ['image' => UploadedFile::fake()->createWithContent('bad.txt', '<svg><script>bad</script></svg>')])
        ->assertUnprocessable();

    BlogUserSuspension::create(['user_id' => 'actor-1', 'reason' => 'Spam', 'suspended_until' => now()->addDay()]);
    postJson('/api/blog/posts', ['category_id' => $category->id, 'title' => 'Blocked', 'body' => 'Body'])
        ->assertForbidden(); // UserSuspendedException

    // Host BlogAuthorizer denial -> 403
    app()->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class implements BlogAuthorizer
    {
        public function allows(BlogAuthorizationContext $context): bool
        {
            return false;
        }
    });

    getJson('/api/blog/moderation/queue')->assertForbidden();
    postJson('/api/blog/categories', ['name' => 'Denied'])->assertForbidden();
});

it('executes full CRUD, editorial publish/unpublish, moderation, suspensions, image upload, and actor-scoped discovery endpoints', function (): void {
    actingAsBlogActor('mod-1');

    $categorySlug = postJson('/api/blog/categories', ['name' => 'Guides', 'order' => 1])
        ->assertCreated()
        ->json('data.slug');

    putJson("/api/blog/categories/{$categorySlug}", ['name' => 'Guides Updated', 'slug' => $categorySlug])
        ->assertOk()
        ->assertJsonPath('data.name', 'Guides Updated');

    patchJson("/api/blog/categories/{$categorySlug}/pin", ['pinned' => true])
        ->assertOk()
        ->assertJsonPath('data.is_pinned', true);

    patchJson("/api/blog/categories/{$categorySlug}/enabled", ['enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.is_enabled', false);

    patchJson("/api/blog/categories/{$categorySlug}/enabled", ['enabled' => true])
        ->assertOk();

    $tagSlug = postJson('/api/blog/tags', ['name' => 'API'])
        ->assertCreated()
        ->json('data.slug');

    putJson("/api/blog/tags/{$tagSlug}", ['name' => 'API v2', 'slug' => $tagSlug])
        ->assertOk()
        ->assertJsonPath('data.name', 'API v2');

    $uploadResponse = post('/api/blog/images', ['image' => makeBlogApiTestPngUpload()], ['Accept' => 'application/json'])
        ->assertCreated();
    $uploadedImageId = (int) $uploadResponse->json('data.id');
    expect($uploadResponse->json('data.url'))->toContain('.webp');

    $categoryId = BlogCategory::query()->where('slug', $categorySlug)->value('id');
    $postSlug = postJson('/api/blog/posts', [
        'category_id' => $categoryId,
        'title' => 'First API post',
        'body' => 'Post content **bold**',
        'featured_image_id' => $uploadedImageId,
        'tags' => ['API v2'],
    ])->assertCreated()->json('data.slug');

    getJson('/api/blog/me/posts?state=draft')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.slug', $postSlug);

    putJson("/api/blog/posts/{$postSlug}", [
        'category_id' => $categoryId,
        'title' => 'Updated API post',
        'slug' => $postSlug,
        'body' => 'Updated post content',
        'featured_image_id' => $uploadedImageId,
        'tags' => [],
    ])->assertOk()->assertJsonPath('data.title', 'Updated API post');

    patchJson("/api/blog/posts/{$postSlug}/publish", [])
        ->assertOk()
        ->assertJsonPath('data.title', 'Updated API post');

    getJson('/api/blog/me/posts?state=published')
        ->assertOk()
        ->assertJsonPath('total', 1);

    patchJson("/api/blog/posts/{$postSlug}/unpublish")
        ->assertOk()
        ->assertJsonPath('data.published_at', null);

    patchJson("/api/blog/posts/{$postSlug}/publish", ['published_at' => now()->subMinute()->toIso8601String()])
        ->assertOk();

    patchJson("/api/blog/posts/{$postSlug}/pin", ['pinned' => true])->assertOk()->assertJsonPath('data.is_pinned', true);
    patchJson("/api/blog/posts/{$postSlug}/lock", ['locked' => true])->assertOk()->assertJsonPath('data.is_locked', true);
    patchJson("/api/blog/posts/{$postSlug}/lock", ['locked' => false])->assertOk()->assertJsonPath('data.is_locked', false);
    patchJson("/api/blog/posts/{$postSlug}/enabled", ['enabled' => false])->assertOk()->assertJsonPath('data.is_enabled', false);
    patchJson("/api/blog/posts/{$postSlug}/enabled", ['enabled' => true])->assertOk();

    $postId = (int) BlogPost::query()->where('slug', $postSlug)->value('id');

    actingAsBlogActor('commenter-1');
    $commentId = postJson('/api/blog/comments', ['post_id' => $postId, 'body' => 'Helpful comment'])
        ->assertCreated()
        ->json('data.id');

    putJson("/api/blog/comments/{$commentId}", ['body' => 'Edited comment'])
        ->assertOk()
        ->assertJsonPath('data.body', 'Edited comment');

    actingAsBlogActor('mod-1');
    postJson('/api/blog/reactions', ['reactable_type' => 'post', 'reactable_id' => $postId, 'type' => 'bookmark'])
        ->assertOk();

    getJson('/api/blog/me/bookmarks')
        ->assertOk()
        ->assertJsonPath('total', 1);

    getJson('/api/blog/me/reputation')
        ->assertOk()
        ->assertJsonStructure(['data', 'total', 'current_page']);

    postJson('/api/blog/flags', ['flaggable_type' => 'comment', 'flaggable_id' => $commentId, 'reason' => 'off_topic'])
        ->assertCreated();

    getJson('/api/blog/moderation/queue')
        ->assertOk()
        ->assertJsonPath('total', 1);

    patchJson("/api/blog/moderation/comment/{$commentId}", ['status' => 'spam'])
        ->assertOk()
        ->assertJsonPath('data.status', 'spam');

    postJson('/api/blog/suspensions', ['user_id' => 'target-user', 'reason' => 'Spamming'])
        ->assertCreated()
        ->assertJsonPath('data.user_id', 'target-user');

    getJson('/api/blog/suspensions')
        ->assertOk()
        ->assertJsonPath('total', 1);

    deleteJson('/api/blog/suspensions/target-user')
        ->assertOk()
        ->assertJsonPath('data.unsuspended', true);

    deleteJson("/api/blog/comments/{$commentId}")->assertNoContent();
    deleteJson("/api/blog/posts/{$postSlug}")->assertNoContent();
    deleteJson("/api/blog/tags/{$tagSlug}")->assertNoContent();
    deleteJson("/api/blog/categories/{$categorySlug}")->assertNoContent();
});
