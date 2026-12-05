<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Support\Tables;

it('creates all 11 core tables and the custom_abilities fixture table', function (): void {
    foreach (Tables::KEYS as $key) {
        expect(Schema::hasTable(Tables::name($key)))->toBeTrue("Missing table for key [{$key}]");
    }
});

it('persists all 10 models via factories using UUID and ULID scalar identities with proper casts and relations', function (): void {
    $authorUuid = Str::uuid()->toString();
    $authorUlid = (string) Str::ulid();

    $category = BlogCategory::factory()->create([
        'name' => 'Engineering',
        'slug' => 'engineering',
    ]);
    $tag = BlogTag::factory()->create([
        'name' => 'Laravel',
        'slug' => 'laravel',
    ]);
    $image = BlogImage::factory()->create([
        'user_id' => $authorUuid,
    ]);
    $post = BlogPost::factory()->create([
        'category_id' => $category->id,
        'author_id' => $authorUuid,
        'featured_image_id' => $image->id,
        'slug' => 'hello-blog',
        'excerpt' => 'Short summary',
    ]);
    $post->tags()->attach($tag->id);

    $comment = BlogComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => $authorUlid,
    ]);
    $reaction = BlogReaction::factory()->create([
        'user_id' => $authorUlid,
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Like,
    ]);
    $flag = BlogFlag::factory()->create([
        'user_id' => $authorUlid,
        'flaggable_type' => 'comment',
        'flaggable_id' => $comment->id,
        'reason' => BlogFlagReason::Spam,
    ]);
    $ledger = BlogReputationLedger::factory()->create([
        'user_id' => $authorUuid,
        'actor_id' => $authorUlid,
        'points' => 50,
        'action' => 'post_published',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);
    $suspension = BlogUserSuspension::factory()->create([
        'user_id' => $authorUlid,
    ]);
    $redirect = BlogSlugRedirect::factory()->create([
        'entity_type' => BlogSlugEntityType::Post->value,
        'entity_id' => $post->id,
        'old_slug' => 'old-hello-blog',
    ]);

    expect($category->getTable())->toBe(Tables::name('categories'))
        ->and($category->getRouteKeyName())->toBe('slug')
        ->and($tag->getTable())->toBe(Tables::name('tags'))
        ->and($tag->getRouteKeyName())->toBe('slug')
        ->and($post->getTable())->toBe(Tables::name('posts'))
        ->and($post->getRouteKeyName())->toBe('slug')
        ->and($comment->getTable())->toBe(Tables::name('comments'))
        ->and($reaction->getTable())->toBe(Tables::name('reactions'))
        ->and($flag->getTable())->toBe(Tables::name('flags'))
        ->and($ledger->getTable())->toBe(Tables::name('reputation_ledgers'))
        ->and($suspension->getTable())->toBe(Tables::name('user_suspensions'))
        ->and($redirect->getTable())->toBe(Tables::name('slug_redirects'))
        ->and($image->getTable())->toBe(Tables::name('images'))
        ->and($post->status)->toBe(BlogContentStatus::Active)
        ->and($post->published_at)->toBeInstanceOf(Carbon::class)
        ->and($post->category?->is($category))->toBeTrue()
        ->and($post->featuredImage?->is($image))->toBeTrue()
        ->and($post->tags->pluck('id')->all())->toBe([$tag->id])
        ->and($category->posts->pluck('id')->all())->toBe([$post->id])
        ->and($tag->posts->pluck('id')->all())->toBe([$post->id])
        ->and($post->comments->pluck('id')->all())->toBe([$comment->id])
        ->and($comment->post?->is($post))->toBeTrue()
        ->and($reaction->scope)->toBe('vote')
        ->and($reaction->created_at)->toBeInstanceOf(Carbon::class)
        ->and($flag->reason)->toBe(BlogFlagReason::Spam);

    blogDatabaseHas(Tables::name('posts'), ['id' => $post->id, 'author_id' => $authorUuid]);
    blogDatabaseHas(Tables::name('comments'), ['id' => $comment->id, 'author_id' => $authorUlid]);
});

it('resolves, finds, and creates tags safely with tag- fallback slugs', function (): void {
    $existing = BlogTag::factory()->create([
        'name' => 'PHP 8.4',
        'slug' => 'php-84',
    ]);

    expect(BlogTag::resolve('   '))->toBeNull()
        ->and(BlogTag::resolve($existing)?->is($existing))->toBeTrue()
        ->and(BlogTag::resolve('php-84', false)?->is($existing))->toBeTrue()
        ->and(BlogTag::resolve('PHP 8.4', false)?->is($existing))->toBeTrue()
        ->and(BlogTag::resolve('Missing Tag', false))->toBeNull();

    $created = BlogTag::resolve('Release Notes');
    $emojiTag = BlogTag::resolve('🚀🔥');

    expect($created)->toBeInstanceOf(BlogTag::class)
        ->and($created?->slug)->toBe('release-notes')
        ->and($emojiTag)->toBeInstanceOf(BlogTag::class)
        ->and($emojiTag?->slug)->toMatch('/\Atag-[a-z0-9]{6}\z/')
        ->and(BlogTag::findByIdentifier('🚀🔥')?->is($emojiTag))->toBeTrue();
});

it('enforces foreign key cascades, nullOnDelete, tag detachments, and unique constraints', function (): void {
    $categoryA = BlogCategory::factory()->create();
    $categoryB = BlogCategory::factory()->create();
    $tag = BlogTag::factory()->create();
    $image = BlogImage::factory()->create();

    $postA = BlogPost::factory()->create([
        'category_id' => $categoryA->id,
        'featured_image_id' => $image->id,
    ]);
    $postA->tags()->attach($tag->id);
    $commentA = BlogComment::factory()->create(['post_id' => $postA->id]);

    $image->delete();
    $postA->refresh();
    expect($postA->featured_image_id)->toBeNull();

    $categoryA->delete();
    blogDatabaseMissing(Tables::name('posts'), ['id' => $postA->id]);
    blogDatabaseMissing(Tables::name('comments'), ['id' => $commentA->id]);
    blogDatabaseMissing(Tables::name('post_tag'), ['post_id' => $postA->id]);

    $postB = BlogPost::factory()->create(['category_id' => $categoryB->id]);
    $postB->tags()->attach($tag->id);
    $tag->delete();
    blogDatabaseHas(Tables::name('posts'), ['id' => $postB->id]);
    blogDatabaseMissing(Tables::name('post_tag'), ['post_id' => $postB->id]);

    $commentB = BlogComment::factory()->create(['post_id' => $postB->id]);
    $postB->delete();
    blogDatabaseMissing(Tables::name('comments'), ['id' => $commentB->id]);

    $userId = Str::uuid()->toString();
    BlogReaction::factory()->create([
        'user_id' => $userId,
        'reactable_type' => 'post',
        'reactable_id' => 42,
        'type' => BlogReactionType::Like,
    ]);
    BlogReaction::factory()->bookmark()->create([
        'user_id' => $userId,
        'reactable_type' => 'post',
        'reactable_id' => 42,
    ]);

    expect(fn () => DB::transaction(static fn () => BlogReaction::factory()->create([
        'user_id' => $userId,
        'reactable_type' => 'post',
        'reactable_id' => 42,
        'type' => BlogReactionType::Dislike,
    ])))->toThrow(QueryException::class);

    BlogSlugRedirect::factory()->create([
        'entity_type' => BlogSlugEntityType::Post->value,
        'entity_id' => 10,
        'old_slug' => 'retired-slug',
    ]);
    expect(fn () => DB::transaction(static fn () => BlogSlugRedirect::factory()->create([
        'entity_type' => BlogSlugEntityType::Post->value,
        'entity_id' => 11,
        'old_slug' => 'retired-slug',
    ])))->toThrow(QueryException::class);

    BlogImage::factory()->create(['directory' => 'images/unique-dir']);
    expect(fn () => DB::transaction(static fn () => BlogImage::factory()->create(['directory' => 'images/unique-dir'])))
        ->toThrow(QueryException::class);
});

it('filters categories, posts, flags, suspensions, and images through scopes and editorial helpers', function (): void {
    $enabledCat = BlogCategory::factory()->create(['name' => 'Beta', 'order' => 2, 'is_pinned' => false, 'is_enabled' => true]);
    $pinnedCat = BlogCategory::factory()->pinned()->create(['name' => 'Alpha', 'order' => 5, 'is_enabled' => true]);
    $disabledCat = BlogCategory::factory()->disabled()->create(['name' => 'Gamma', 'order' => 1]);

    expect(BlogCategory::query()->ordered()->pluck('id')->all())->toBe([$pinnedCat->id, $disabledCat->id, $enabledCat->id])
        ->and(BlogCategory::query()->enabled()->pluck('id')->all())->not->toContain($disabledCat->id)
        ->and(BlogCategory::query()->pinned()->pluck('id')->all())->toBe([$pinnedCat->id]);

    $visiblePost = BlogPost::factory()->create(['category_id' => $enabledCat->id, 'published_at' => now()->subMinute()]);
    $pinnedPost = BlogPost::factory()->pinned()->create(['category_id' => $pinnedCat->id, 'published_at' => now()->subMinute()]);
    $draftPost = BlogPost::factory()->draft()->create(['category_id' => $enabledCat->id]);
    $scheduledPost = BlogPost::factory()->scheduled()->create(['category_id' => $enabledCat->id]);
    $disabledPost = BlogPost::factory()->disabled()->create(['category_id' => $enabledCat->id]);
    $pendingPost = BlogPost::factory()->pending()->create(['category_id' => $enabledCat->id]);
    $flaggedPost = BlogPost::factory()->flagged()->create(['category_id' => $enabledCat->id]);
    $spamPost = BlogPost::factory()->spam()->create(['category_id' => $enabledCat->id]);
    $disabledCategoryPost = BlogPost::factory()->create(['category_id' => $disabledCat->id]);

    expect($visiblePost->isPublished())->toBeTrue()
        ->and($visiblePost->isActive())->toBeTrue()
        ->and($visiblePost->isDraft())->toBeFalse()
        ->and($draftPost->isDraft())->toBeTrue()
        ->and($draftPost->isPublished())->toBeFalse()
        ->and($scheduledPost->isScheduled())->toBeTrue()
        ->and($scheduledPost->isPublished())->toBeFalse()
        ->and($pendingPost->isActive())->toBeFalse()
        ->and(BlogPost::query()->draft()->pluck('id')->all())->toBe([$draftPost->id])
        ->and(BlogPost::query()->scheduled()->pluck('id')->all())->toBe([$scheduledPost->id])
        ->and(BlogPost::query()->published()->pluck('id')->all())->not->toContain($draftPost->id, $scheduledPost->id)
        ->and(BlogPost::query()->pending()->pluck('id')->all())->toEqualCanonicalizing([$pendingPost->id, $flaggedPost->id])
        ->and(BlogPost::query()->pinned()->pluck('id')->all())->toBe([$pinnedPost->id])
        ->and(BlogPost::query()->enabled()->pluck('id')->all())->not->toContain($disabledPost->id)
        ->and(BlogPost::query()->publiclyVisible()->pluck('id')->all())->toEqualCanonicalizing([$visiblePost->id, $pinnedPost->id]);

    $unresolvedFlag = BlogFlag::factory()->create(['resolved_at' => null]);
    $resolvedFlag = BlogFlag::factory()->resolved()->create();
    expect($unresolvedFlag->isResolved())->toBeFalse()
        ->and($resolvedFlag->isResolved())->toBeTrue()
        ->and(BlogFlag::query()->unresolved()->pluck('id')->all())->toBe([$unresolvedFlag->id]);

    $permSuspension = BlogUserSuspension::factory()->permanent()->create();
    $tempSuspension = BlogUserSuspension::factory()->create(['suspended_until' => now()->addDay()]);
    $expiredSuspension = BlogUserSuspension::factory()->expired()->create();
    expect($permSuspension->isCurrentlySuspended())->toBeTrue()
        ->and($tempSuspension->isCurrentlySuspended())->toBeTrue()
        ->and($expiredSuspension->isCurrentlySuspended())->toBeFalse()
        ->and(BlogUserSuspension::query()->active()->pluck('id')->all())->toEqualCanonicalizing([$permSuspension->id, $tempSuspension->id]);

    $unattachedImage = BlogImage::factory()->create();
    $attachedImage = BlogImage::factory()->create(['imageable_type' => 'post', 'imageable_id' => $visiblePost->id]);
    expect(BlogImage::query()->unattached()->pluck('id')->all())->toBe([$unattachedImage->id])
        ->and(BlogImage::query()->attachedTo('post', $visiblePost->id)->pluck('id')->all())->toBe([$attachedImage->id]);
});

it('increments and decrements reaction counters on BlogPost and BlogComment with a zero floor', function (): void {
    $post = BlogPost::factory()->create();
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);

    foreach ([$post, $comment] as $reactable) {
        $reactable->decrementLikes();
        $reactable->decrementDislikes();
        $reactable->decrementBookmarks();
        $reactable->refresh();

        expect($reactable->likes_count)->toBe(0)
            ->and($reactable->dislikes_count)->toBe(0)
            ->and($reactable->bookmarks_count)->toBe(0);

        $reactable->incrementLikes();
        $reactable->incrementDislikes();
        $reactable->incrementBookmarks();
        $reactable->refresh();

        expect($reactable->likes_count)->toBe(1)
            ->and($reactable->dislikes_count)->toBe(1)
            ->and($reactable->bookmarks_count)->toBe(1);

        $reactable->decrementLikes();
        $reactable->decrementLikes();
        $reactable->decrementDislikes();
        $reactable->decrementBookmarks();
        $reactable->refresh();

        expect($reactable->likes_count)->toBe(0)
            ->and($reactable->dislikes_count)->toBe(0)
            ->and($reactable->bookmarks_count)->toBe(0);
    }
});
