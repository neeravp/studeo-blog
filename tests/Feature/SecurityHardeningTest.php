<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\AwardBlogReputationPointsAction;
use Studeo\Blog\Actions\CreateBlogPostAction;
use Studeo\Blog\Actions\DeleteBlogCategoryAction;
use Studeo\Blog\Actions\DeleteBlogCommentAction;
use Studeo\Blog\Actions\DeleteBlogPostAction;
use Studeo\Blog\Actions\FlagBlogContentAction;
use Studeo\Blog\Actions\SaveBlogCategoryAction;
use Studeo\Blog\Actions\SaveBlogTagAction;
use Studeo\Blog\Actions\SuspendBlogUserAction;
use Studeo\Blog\Actions\ToggleBlogReactionAction;
use Studeo\Blog\Actions\UpdateBlogPostAction;
use Studeo\Blog\Blog;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCategoryInput;
use Studeo\Blog\Data\BlogFlagInput;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Data\BlogReactionInput;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Data\BlogTagInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Events\BlogContentFlagged;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Queries\GetBlogPostBySlugQuery;
use Studeo\Blog\Queries\GetPendingModerationQueueQuery;
use Studeo\Blog\Queries\SearchBlogPostsQuery;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

afterEach(function (): void {
    Blog::flushState();
});

function setBlogSecurityActor(?string $actorId): void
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

function bootBlogApiForSecurityTests(): void
{
    Blog::flushState();
    config()->set('blog.routes.enabled', true);
    (new BlogServiceProvider(app()))->boot();
}

/**
 * @param  list<BlogAbility>  $allowedAbilities
 */
function allowOnlyBlogAbilities(array $allowedAbilities): void
{
    app()->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class($allowedAbilities) implements BlogAuthorizer
    {
        /**
         * @param  list<BlogAbility>  $allowedAbilities
         */
        public function __construct(private readonly array $allowedAbilities) {}

        public function allows(BlogAuthorizationContext $context): bool
        {
            return in_array($context->ability, $this->allowedAbilities, true);
        }
    });
}

it('blocks pin/lock/publish privilege escalation via HTTP and enforces abilities on CreateBlogPostAction', function (): void {
    bootBlogApiForSecurityTests();
    $category = BlogCategory::factory()->create();

    allowOnlyBlogAbilities([BlogAbility::PostCreate, BlogAbility::PostUpdate]);
    setBlogSecurityActor('regular-user');

    $created = postJson('/api/blog/posts', [
        'category_id' => $category->id,
        'title' => 'Escalation attempt',
        'body' => 'Trying to pin and lock via HTTP.',
        'is_pinned' => true,
        'is_locked' => true,
    ])->assertCreated();

    $postSlug = (string) $created->json('data.slug');
    $post = BlogPost::query()->where('slug', $postSlug)->firstOrFail();

    expect($created->json('data.is_pinned'))->toBeFalse()
        ->and($created->json('data.is_locked'))->toBeFalse()
        ->and($post->is_pinned)->toBeFalse()
        ->and($post->is_locked)->toBeFalse()
        ->and($post->published_at)->toBeNull();

    // Attempting to publish via HTTP create without PostPublish is denied with 403.
    postJson('/api/blog/posts', [
        'category_id' => $category->id,
        'title' => 'Publish escalation attempt',
        'body' => 'Trying to publish without permission.',
        'published_at' => now()->toIso8601String(),
    ])->assertForbidden();

    $post->update(['is_pinned' => true]);

    $updated = putJson("/api/blog/posts/{$post->slug}", [
        'category_id' => $category->id,
        'title' => 'Edited preserving pin',
        'slug' => $post->slug,
        'body' => 'Trying to lock and publish via HTTP edit.',
        'published_at' => now()->subMinute()->toIso8601String(),
        'is_pinned' => false,
        'is_locked' => true,
    ])->assertOk();

    $post->refresh();
    expect($updated->json('data.is_pinned'))->toBeTrue()
        ->and($updated->json('data.is_locked'))->toBeFalse()
        ->and($post->is_pinned)->toBeTrue()
        ->and($post->is_locked)->toBeFalse()
        ->and($post->published_at)->toBeNull();

    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'regular-user',
        'title' => 'Direct pin denied',
        'body' => 'Body',
        'is_pinned' => true,
    ])))->toThrow(AuthorizationException::class);

    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'regular-user',
        'title' => 'Direct lock denied',
        'body' => 'Body',
        'is_locked' => true,
    ])))->toThrow(AuthorizationException::class);

    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'regular-user',
        'title' => 'Direct publish denied',
        'body' => 'Body',
        'published_at' => now(),
    ])))->toThrow(AuthorizationException::class);

    allowOnlyBlogAbilities([BlogAbility::PostCreate, BlogAbility::PostPublish, BlogAbility::PostPin, BlogAbility::PostLock]);
    $privileged = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'mod-user',
        'title' => 'Direct pin, lock, and publish allowed',
        'body' => 'Body',
        'published_at' => now()->subMinute(),
        'is_pinned' => true,
        'is_locked' => true,
    ]));

    expect($privileged->is_pinned)->toBeTrue()
        ->and($privileged->is_locked)->toBeTrue()
        ->and($privileged->isPublished())->toBeTrue();
});

it('hardens post creation and updates against missing categories, suspensions, pin preservation, and profanity', function (): void {
    $category = BlogCategory::factory()->create();
    $create = app(CreateBlogPostAction::class);
    $update = app(UpdateBlogPostAction::class);

    expect(fn () => $create(BlogPostInput::fromValidated([
        'category_id' => 999999,
        'author_id' => 'author-1',
        'title' => 'Missing category post',
        'body' => 'Body',
    ])))->toThrow(BlogContentNotFoundException::class, 'category');

    $post = $create(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Pinned clean post',
        'body' => 'Initial clean body.',
        'is_pinned' => true,
    ]));

    expect(fn () => $update($post, BlogPostInput::fromValidated([
        'category_id' => 999999,
        'author_id' => 'author-1',
        'title' => 'Moved to missing category',
        'body' => 'Body',
    ]), 'author-1'))->toThrow(BlogContentNotFoundException::class, 'category');

    $preservedPin = $update($post->refresh(), BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Updated title without pin flag',
        'body' => 'Clean updated body.',
    ]), 'author-1');

    expect($preservedPin->is_pinned)->toBeTrue()
        ->and($preservedPin->status)->toBe(BlogContentStatus::Active);

    $quarantined = $update($preservedPin->refresh(), BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Clean title',
        'body' => 'Now contains casino spam.',
    ]), 'author-1');

    expect($quarantined->status)->toBe(BlogContentStatus::PendingModeration);

    $stillPending = $update($quarantined->refresh(), BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Cleaned title',
        'body' => 'Cleaned body waiting for moderator approval.',
    ]), 'author-1');

    expect($stillPending->status)->toBe(BlogContentStatus::PendingModeration);

    app(SuspendBlogUserAction::class)('suspended-editor', 'Abuse', 'mod-1');
    expect(fn () => $update($preservedPin->refresh(), BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'suspended-editor',
        'title' => 'Blocked edit',
        'body' => 'Blocked edit body.',
    ]), 'suspended-editor'))->toThrow(UserSuspendedException::class);
});

it('scopes the moderation queue strictly to the actor granted moderation abilities', function (): void {
    bootBlogApiForSecurityTests();

    $activePost = BlogPost::factory()->create();
    $pendingPost = BlogPost::factory()->pending()->create(['body' => 'Pending post item']);
    $pendingComment = BlogComment::factory()->pending()->create(['post_id' => $activePost->id, 'body' => 'Pending comment item']);

    setBlogSecurityActor('comment-mod');
    allowOnlyBlogAbilities([BlogAbility::CommentModerate]);

    $commentOnly = getJson('/api/blog/moderation/queue')->assertOk();
    expect($commentOnly->json('total'))->toBe(1)
        ->and($commentOnly->json('data.0.content_type'))->toBe('comment')
        ->and($commentOnly->json('data.0.content_id'))->toBe($pendingComment->id);

    getJson('/api/blog/moderation/queue?type=post')->assertForbidden();
    getJson('/api/blog/moderation/queue?type=comment')->assertOk()->assertJsonPath('total', 1);

    setBlogSecurityActor('post-mod');
    allowOnlyBlogAbilities([BlogAbility::PostModerate]);

    $postsOnly = getJson('/api/blog/moderation/queue')->assertOk();
    expect($postsOnly->json('total'))->toBe(1)
        ->and($postsOnly->json('data.0.content_type'))->toBe('post')
        ->and($postsOnly->json('data.0.content_id'))->toBe($pendingPost->id);

    getJson('/api/blog/moderation/queue?type=comment')->assertForbidden();

    $queueQuery = app(GetPendingModerationQueueQuery::class);
    $emptyResult = $queueQuery(type: []);
    $invalidResult = $queueQuery(type: ['unknown']);

    expect($emptyResult)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($emptyResult->total())->toBe(0)
        ->and($invalidResult->total())->toBe(0);
});

it('blocks suspended users from reacting, bookmarking, and flagging content', function (): void {
    bootBlogApiForSecurityTests();

    $post = BlogPost::factory()->create(['author_id' => 'content-author', 'likes_count' => 0, 'bookmarks_count' => 0]);
    app(SuspendBlogUserAction::class)('suspended-actor', 'Abuse', 'mod-1');

    expect(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'suspended-actor',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Like,
    ])))->toThrow(UserSuspendedException::class);

    expect(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'suspended-actor',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Bookmark,
    ])))->toThrow(UserSuspendedException::class);

    expect(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'suspended-actor',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => BlogFlagReason::Spam,
    ])))->toThrow(UserSuspendedException::class);

    setBlogSecurityActor('suspended-actor');
    postJson('/api/blog/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'like'])->assertForbidden();
    postJson('/api/blog/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam'])->assertForbidden();

    $post->refresh();
    expect($post->likes_count)->toBe(0)
        ->and($post->bookmarks_count)->toBe(0)
        ->and(BlogReaction::query()->count())->toBe(0)
        ->and(BlogFlag::query()->count())->toBe(0)
        ->and(BlogReputationLedger::query()->count())->toBe(0);
});

it('reverses exact capped post_published points, skips pending or draft posts, and deduplicates one-shot reversals', function (): void {
    $category = BlogCategory::factory()->create();
    $createPost = app(CreateBlogPostAction::class);
    $deletePost = app(DeleteBlogPostAction::class);
    $award = app(AwardBlogReputationPointsAction::class);

    $pendingPost = $createPost(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'pending-post-author',
        'title' => 'Pending post',
        'body' => 'Contains viagra spam.',
        'published_at' => now()->subMinute(),
    ]));

    $deletePost($pendingPost, 'mod-1');

    expect(BlogReputationLedger::query()->user('pending-post-author')->count())->toBe(0);

    config(['blog.reputation.daily_cap' => 30]);
    $award(BlogReputationPointInput::fromValidated([
        'user_id' => 'capped-post-author',
        'points' => 20,
        'action' => 'seed_bonus',
    ]));

    $cappedPost = $createPost(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'capped-post-author',
        'title' => 'Partially capped post',
        'body' => 'Clean post body.',
        'published_at' => now()->subMinute(),
    ]));

    expect((int) BlogReputationLedger::query()->user('capped-post-author')->sum('points'))->toBe(30);

    $deletePost($cappedPost, 'mod-1');

    expect((int) BlogReputationLedger::query()->user('capped-post-author')->sum('points'))->toBe(20);
    blogDatabaseHas('blog_reputation_ledgers', [
        'user_id' => 'capped-post-author',
        'points' => -10,
        'action' => 'post_deleted',
        'reference_type' => 'post',
        'reference_id' => $cappedPost->id,
    ]);

    $firstOneShot = $award(BlogReputationPointInput::fromValidated([
        'user_id' => 'oneshot-user',
        'points' => -10,
        'action' => 'comment_deleted',
        'reference_type' => 'comment',
        'reference_id' => 987,
        'is_reversal' => true,
    ]));
    $duplicateOneShot = $award(BlogReputationPointInput::fromValidated([
        'user_id' => 'oneshot-user',
        'points' => -10,
        'action' => 'comment_deleted',
        'reference_type' => 'comment',
        'reference_id' => 987,
        'is_reversal' => true,
    ]));

    expect($firstOneShot)->not->toBeNull()
        ->and($duplicateOneShot)->toBeNull()
        ->and(BlogReputationLedger::query()->user('oneshot-user')->count())->toBe(1);
});

it('does not downgrade Spam or PendingModeration targets on flag threshold and prevents unsigned counter underflow', function (): void {
    config()->set('blog.moderation.flag_threshold_for_quarantine', 1);

    $spamPost = BlogPost::factory()->spam()->create();
    $pendingComment = BlogComment::factory()->pending()->create(['post_id' => $spamPost->id]);
    $zeroComment = BlogComment::factory()->create([
        'post_id' => $spamPost->id,
        'likes_count' => 0,
        'dislikes_count' => 0,
        'bookmarks_count' => 0,
    ]);

    Event::fake([BlogContentFlagged::class]);

    $flagAction = app(FlagBlogContentAction::class);
    $flagAction(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $spamPost->id,
        'reason' => BlogFlagReason::Spam,
    ]));
    $flagAction(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-2',
        'flaggable_type' => 'comment',
        'flaggable_id' => $pendingComment->id,
        'reason' => BlogFlagReason::Inappropriate,
    ]));

    expect($spamPost->fresh()?->status)->toBe(BlogContentStatus::Spam)
        ->and($pendingComment->fresh()?->status)->toBe(BlogContentStatus::PendingModeration);

    Event::assertDispatched(BlogContentFlagged::class, 2);
    Event::assertDispatched(BlogContentFlagged::class, static fn (BlogContentFlagged $e): bool => $e->quarantined === false);

    $zeroPost = BlogPost::factory()->create(['likes_count' => 0, 'dislikes_count' => 0, 'bookmarks_count' => 0]);

    foreach ([$zeroPost, $zeroComment] as $reactable) {
        $reactable->decrementLikes();
        $reactable->decrementDislikes();
        $reactable->decrementBookmarks();
        $reactable->refresh();

        expect($reactable->likes_count)->toBe(0)
            ->and($reactable->dislikes_count)->toBe(0)
            ->and($reactable->bookmarks_count)->toBe(0);
    }
});

it('purges polymorphic reactions, flags, and redirects across deleted comments, posts, and categories', function (): void {
    Storage::fake('public');
    $react = app(ToggleBlogReactionAction::class);
    $flag = app(FlagBlogContentAction::class);

    $post = BlogPost::factory()->create(['author_id' => 'author-1']);
    $comment = BlogComment::factory()->create(['post_id' => $post->id, 'author_id' => 'author-2']);
    $react(BlogReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'comment', 'reactable_id' => $comment->id, 'type' => BlogReactionType::Like]));
    $flag(BlogFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'comment', 'flaggable_id' => $comment->id, 'reason' => BlogFlagReason::Spam]));

    app(DeleteBlogCommentAction::class)($comment, 'mod-1');

    blogDatabaseMissing('blog_reactions', ['reactable_type' => 'comment', 'reactable_id' => $comment->id]);
    blogDatabaseMissing('blog_flags', ['flaggable_type' => 'comment', 'flaggable_id' => $comment->id]);

    $pComment = BlogComment::factory()->create(['post_id' => $post->id, 'author_id' => 'author-3']);
    $react(BlogReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => BlogReactionType::Like]));
    $flag(BlogFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'comment', 'flaggable_id' => $pComment->id, 'reason' => BlogFlagReason::Spam]));
    BlogSlugRedirect::create(['entity_type' => 'post', 'entity_id' => $post->id, 'old_slug' => 'old-post-redirect']);

    app(DeleteBlogPostAction::class)($post, 'mod-1');

    blogDatabaseMissing('blog_reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id]);
    blogDatabaseMissing('blog_flags', ['flaggable_type' => 'comment', 'flaggable_id' => $pComment->id]);
    blogDatabaseMissing('blog_slug_redirects', ['entity_type' => 'post', 'entity_id' => $post->id]);

    $category = BlogCategory::factory()->create();
    $cPost = BlogPost::factory()->create(['category_id' => $category->id, 'author_id' => 'author-1']);
    $cComment = BlogComment::factory()->create(['post_id' => $cPost->id, 'author_id' => 'author-2']);
    $react(BlogReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'post', 'reactable_id' => $cPost->id, 'type' => BlogReactionType::Bookmark]));
    $flag(BlogFlagInput::fromValidated(['user_id' => 'flagger-2', 'flaggable_type' => 'comment', 'flaggable_id' => $cComment->id, 'reason' => BlogFlagReason::Spam]));
    BlogSlugRedirect::create(['entity_type' => 'category', 'entity_id' => $category->id, 'old_slug' => 'old-cat-redirect']);

    app(DeleteBlogCategoryAction::class)($category, 'mod-1');

    expect(BlogReaction::query()->count())->toBe(0)
        ->and(BlogFlag::query()->count())->toBe(0)
        ->and(BlogSlugRedirect::query()->count())->toBe(0);
});

it('normalizes hostile slugs across actions and safely handles blank or symbol-only tags', function (): void {
    $saveCategory = app(SaveBlogCategoryAction::class);
    $saveTag = app(SaveBlogTagAction::class);
    $createPost = app(CreateBlogPostAction::class);
    $updatePost = app(UpdateBlogPostAction::class);

    $category = $saveCategory(BlogCategoryInput::fromValidated([
        'name' => 'Category',
        'slug' => '../../admin/panel',
    ]), 'mod-1');

    $tag = $saveTag(BlogTagInput::fromValidated([
        'name' => 'Tag',
        'slug' => 'https://evil.test/foo',
    ]), 'mod-1');

    $post = $createPost(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Safe slug post',
        'body' => 'Body',
        'slug' => '!!!',
    ]));
    $createdSlug = $post->slug;

    $updated = $updatePost($post, BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Updated',
        'body' => 'Body',
        'slug' => '../evil/path',
    ]), 'author-1');

    expect($category->slug)->toBe('adminpanel')
        ->and($tag->slug)->toBe('httpseviltestfoo')
        ->and($createdSlug)->toMatch('/\Apost-[a-z0-9]{6}\z/')
        ->and($updated->slug)->toBe('evilpath')
        ->and(BlogTag::resolve('   '))->toBeNull();

    $emojiTagOne = BlogTag::resolve('🔥🔥🔥');
    $emojiTagTwo = BlogTag::resolve('🚀✨');

    expect($emojiTagOne)->not->toBeNull()
        ->and($emojiTagOne?->slug)->toMatch('/\Atag-[a-z0-9]{6}\z/')
        ->and($emojiTagTwo)->not->toBeNull()
        ->and($emojiTagTwo?->slug)->toMatch('/\Atag-[a-z0-9]{6}\z/')
        ->and($emojiTagTwo?->id)->not->toBe($emojiTagOne?->id);
});

it('escapes SQL LIKE wildcards and ignores blank search terms in SearchBlogPostsQuery', function (): void {
    $category = BlogCategory::factory()->create();
    $percentPost = BlogPost::factory()->create(['category_id' => $category->id, 'title' => 'Achieving 100% test coverage']);
    $underscorePost = BlogPost::factory()->create(['category_id' => $category->id, 'title' => 'Naming snake_case variables']);
    BlogPost::factory()->create(['category_id' => $category->id, 'title' => 'Plain unrelated topic']);

    $search = app(SearchBlogPostsQuery::class);

    expect($search('')->total())->toBe(0)
        ->and($search('   ')->total())->toBe(0)
        ->and($search('%')->total())->toBe(1)
        ->and($search('%')->pluck('id')->all())->toBe([$percentPost->id])
        ->and($search('100%')->pluck('id')->all())->toBe([$percentPost->id])
        ->and($search('_')->total())->toBe(1)
        ->and($search('_')->pluck('id')->all())->toBe([$underscorePost->id])
        ->and($search('snake_case')->pluck('id')->all())->toBe([$underscorePost->id]);
});

it('renders sanitized body_html on HTTP responses, hides non-active comments on detail reads, and isolates /me/posts by actor', function (): void {
    bootBlogApiForSecurityTests();
    setBlogSecurityActor('writer-1');

    $category = BlogCategory::factory()->create();

    $postResponse = postJson('/api/blog/posts', [
        'category_id' => $category->id,
        'title' => 'Markdown API response',
        'body' => '**Bold** <script>alert(1)</script>',
    ])->assertCreated();

    $postSlug = (string) $postResponse->json('data.slug');
    $post = BlogPost::query()->where('slug', $postSlug)->firstOrFail();

    expect($postResponse->json('data.body_html'))->toContain('<strong>Bold</strong>', '&lt;script&gt;')
        ->and($postResponse->json('data.body_html'))->not->toContain('<script>');

    $updatedPostResponse = putJson("/api/blog/posts/{$postSlug}", [
        'category_id' => $category->id,
        'title' => 'Updated Markdown API response',
        'slug' => $postSlug,
        'body' => 'Updated *article*',
    ])->assertOk();

    expect($updatedPostResponse->json('data.body_html'))->toContain('<em>article</em>');

    $publishedResponse = patchJson("/api/blog/posts/{$postSlug}/publish", [])->assertOk();
    expect($publishedResponse->json('data.body_html'))->toContain('<em>article</em>');

    $commentResponse = postJson('/api/blog/comments', [
        'post_id' => $post->id,
        'body' => '**Inline** comment <script>bad</script>',
    ])->assertCreated();
    $commentId = (int) $commentResponse->json('data.id');

    expect($commentResponse->json('data.body_html'))->toContain('<strong>Inline</strong>', '&lt;script&gt;')
        ->and($commentResponse->json('data.body_html'))->not->toContain('<p>', '<script>');

    $updatedCommentResponse = putJson("/api/blog/comments/{$commentId}", [
        'body' => 'Edited *inline* comment',
    ])->assertOk();

    expect($updatedCommentResponse->json('data.body_html'))->toContain('<em>inline</em>')
        ->and($updatedCommentResponse->json('data.body_html'))->not->toContain('<p>');

    BlogComment::factory()->flagged()->create(['post_id' => $post->id]);
    $detail = app(GetBlogPostBySlugQuery::class)($postSlug);

    expect($detail)->not->toBeNull()
        ->and($detail?->comments)->toHaveCount(1);

    // /me/posts isolates drafts/published strictly to authenticated actor even if author_id query param is passed.
    BlogPost::factory()->draft()->create(['category_id' => $category->id, 'author_id' => 'writer-2', 'title' => 'Other Author Draft']);
    $myPosts = getJson('/api/blog/me/posts?state=all&author_id=writer-2')->assertOk();

    expect($myPosts->json('total'))->toBe(1)
        ->and($myPosts->json('data.0.author_id'))->toBe('writer-1');
});
