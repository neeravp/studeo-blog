<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\BlogImageException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Services\BlogContentCleanupService;
use Studeo\Blog\Services\BlogImageAttachmentService;
use Studeo\Blog\Services\BlogModerationTransitionService;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Blog\Services\BlogProfanityFilterService;
use Studeo\Blog\Services\BlogReactionReputationService;
use Studeo\Blog\Services\BlogReputationPolicyService;
use Studeo\Blog\Services\BlogSlugRedirectService;
use Studeo\Images\Images;

function serviceTestPngBytes(int $width = 120, int $height = 90): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#0f172a'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

beforeEach(function (): void {
    BlogProfanityFilterService::clearCache();
    Storage::fake('public');
});

it('enforces active suspensions and ignores expired suspensions in BlogParticipationGuard', function (): void {
    $guard = app(BlogParticipationGuard::class);

    $guard->ensureNotSuspended('clean-user');

    BlogUserSuspension::create([
        'user_id' => 'expired-user',
        'reason' => 'Old infraction',
        'suspended_until' => now()->subMinute(),
    ]);

    $guard->ensureNotSuspended('expired-user');

    BlogUserSuspension::create([
        'user_id' => 'temp-suspended',
        'reason' => 'Spamming comments',
        'suspended_until' => now()->addHour(),
    ]);

    expect(fn () => $guard->ensureNotSuspended('temp-suspended'))
        ->toThrow(UserSuspendedException::class, 'Spamming comments');

    BlogUserSuspension::create([
        'user_id' => 'perm-suspended',
        'reason' => 'Permanent ban',
        'suspended_until' => null,
    ]);

    expect(fn () => $guard->ensureNotSuspended('perm-suspended'))
        ->toThrow(UserSuspendedException::class, 'Permanent ban');
});

it('loads banned words portably, refreshes cache on config changes, and checks comment link limits in BlogProfanityFilterService', function (): void {
    $filter = app(BlogProfanityFilterService::class);

    expect($filter->containsProfanity('This mentions viagra and casino offers.'))->toBeTrue()
        ->and($filter->containsProfanity('Watch out for free-crypto links!'))->toBeTrue()
        ->and($filter->containsProfanity('A puppy will scamper happily across the yard.'))->toBeFalse();

    config()->set('blog.moderation.auto_filter_profanity', false);
    expect($filter->containsProfanity('This mentions viagra and scam!'))->toBeFalse();
    config()->set('blog.moderation.auto_filter_profanity', true);

    $tempFile = tempnam(sys_get_temp_dir(), 'blog_words_');
    file_put_contents($tempFile, "# Comment\r\nforbiddenword\r\nbanned phrase\r\n");

    try {
        config()->set('blog.moderation.banned_words_file', $tempFile);

        expect($filter->loadBannedKeywords())->toBe(['forbiddenword', 'banned phrase'])
            ->and($filter->containsProfanity('Contains ForbiddenWord inside.'))->toBeTrue()
            ->and($filter->containsProfanity('Has banned phrase in text.'))->toBeTrue()
            ->and($filter->containsProfanity('Clean text with no banned terms.'))->toBeFalse();
    } finally {
        @unlink($tempFile);
    }

    config()->set('blog.moderation.banned_words_file', '/nonexistent/path/banned_words.txt');
    config()->set('blog.moderation.banned_keywords', ['fallbackterm']);
    BlogProfanityFilterService::clearCache();

    expect($filter->loadBannedKeywords())->toBe(['fallbackterm'])
        ->and($filter->containsProfanity('Contains fallbackterm here.'))->toBeTrue();

    config()->set('blog.moderation.max_links_per_comment', 2);

    $twoLinks = 'See https://one.example.test and <a href="https://two.example.test">two</a>.';
    $threeLinks = $twoLinks.' Plus https://three.example.test';

    expect($filter->countLinks($twoLinks))->toBe(2)
        ->and($filter->exceedsLinkLimit($twoLinks))->toBeFalse()
        ->and($filter->countLinks($threeLinks))->toBe(3)
        ->and($filter->exceedsLinkLimit($threeLinks))->toBeTrue();
});

it('enforces daily cap, pair deduplication, cap-neutral reversals and exact reversal policy in BlogReputationPolicyService', function (): void {
    $policy = app(BlogReputationPolicyService::class);

    config()->set('blog.reputation.enabled', false);
    expect($policy->resolveEffectivePoints(BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => 50,
        'action' => 'post_published',
    ])))->toBe(0);

    config()->set('blog.reputation.enabled', true);
    config()->set('blog.reputation.daily_cap', 100);

    // Non-repeatable one-shot dedup
    $postAward = BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => 60,
        'action' => 'post_published',
        'reference_type' => 'post',
        'reference_id' => 10,
    ]);
    expect($policy->resolveEffectivePoints($postAward))->toBe(60);

    BlogReputationLedger::create($postAward->toArray());
    expect($policy->resolveEffectivePoints($postAward))->toBe(0);

    // Repeatable like_received / like_removed pair scoped by actor_id
    $likeAward = BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 10,
    ]);
    $likeRemove = BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'actor_id' => 'voter-1',
        'points' => -5,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 10,
        'is_reversal' => true,
    ]);

    expect($policy->resolveEffectivePoints($likeRemove))->toBe(0)
        ->and($policy->resolveEffectivePoints($likeAward))->toBe(5);

    BlogReputationLedger::create($likeAward->toArray());
    expect($policy->resolveEffectivePoints($likeAward))->toBe(0);

    // Exact recorded reversal even if points passed differs
    $likeRemoveWrongPoints = BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'actor_id' => 'voter-1',
        'points' => -99,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 10,
        'is_reversal' => true,
    ]);
    expect($policy->resolveEffectivePoints($likeRemoveWrongPoints))->toBe(-5);

    // Positive reversal (dislike_removed) does NOT consume daily cap
    BlogReputationLedger::create([
        'user_id' => 'user-1',
        'actor_id' => 'voter-2',
        'points' => -2,
        'action' => 'dislike_received',
        'reference_type' => 'post',
        'reference_id' => 10,
    ]);
    BlogReputationLedger::create([
        'user_id' => 'user-1',
        'actor_id' => 'voter-2',
        'points' => 2,
        'action' => 'dislike_removed',
        'reference_type' => 'post',
        'reference_id' => 10,
    ]);

    // Today's gained non-reversal points = 60 + 5 = 65 -> remaining cap = 35
    $bonus = BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => 50,
        'action' => 'editorial_bonus',
    ]);
    expect($policy->resolveEffectivePoints($bonus))->toBe(35);

    // Negative penalty bypasses daily cap even when today's cap is saturated
    $penalty = BlogReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => -15,
        'action' => 'manual_penalty',
    ]);
    expect($policy->resolveEffectivePoints($penalty))->toBe(-15);
});

it('builds scoped reaction reputation transitions including like_given in BlogReactionReputationService', function (): void {
    $service = app(BlogReactionReputationService::class);

    $applyLike = $service->transitionsFor('author-1', 'voter-1', BlogReactionType::Like, 'post', 5, false);
    $revertLike = $service->transitionsFor('author-1', 'voter-1', BlogReactionType::Like, 'post', 5, true);
    $applyDislike = $service->transitionsFor('author-1', 'voter-1', BlogReactionType::Dislike, 'comment', 8, false);
    $revertDislike = $service->transitionsFor('author-1', 'voter-1', BlogReactionType::Dislike, 'comment', 8, true);
    $bookmark = $service->transitionsFor('author-1', 'voter-1', BlogReactionType::Bookmark, 'post', 5, false);

    expect($applyLike)->toHaveCount(2)
        ->and($applyLike[0]->toArray())->toMatchArray([
            'user_id' => 'author-1',
            'actor_id' => 'voter-1',
            'points' => 5,
            'action' => 'like_received',
            'reference_type' => 'post',
            'reference_id' => 5,
            'is_reversal' => false,
        ])
        ->and($applyLike[1]->toArray())->toMatchArray([
            'user_id' => 'voter-1',
            'actor_id' => 'voter-1',
            'points' => 1,
            'action' => 'like_given',
            'reference_type' => 'post',
            'reference_id' => 5,
            'is_reversal' => false,
        ])
        ->and($revertLike)->toHaveCount(2)
        ->and($revertLike[0]->action)->toBe('like_removed')
        ->and($revertLike[0]->points)->toBe(-5)
        ->and($revertLike[0]->is_reversal)->toBeTrue()
        ->and($revertLike[1]->action)->toBe('like_given_removed')
        ->and($revertLike[1]->points)->toBe(-1)
        ->and($revertLike[1]->is_reversal)->toBeTrue()
        ->and($applyDislike)->toHaveCount(1)
        ->and($applyDislike[0]->action)->toBe('dislike_received')
        ->and($applyDislike[0]->points)->toBe(-2)
        ->and($revertDislike)->toHaveCount(1)
        ->and($revertDislike[0]->action)->toBe('dislike_removed')
        ->and($revertDislike[0]->points)->toBe(2)
        ->and($revertDislike[0]->is_reversal)->toBeTrue()
        ->and($bookmark)->toBe([]);
});

it('synchronizes comment counters and enforces atomic first-publish and first-comment-approval reputation in BlogModerationTransitionService', function (): void {
    $service = app(BlogModerationTransitionService::class);
    $post = BlogPost::factory()->draft()->create(['author_id' => 'post-author', 'comments_count' => 0]);
    $comment = BlogComment::factory()->pending()->create(['post_id' => $post->id, 'author_id' => 'comment-author']);

    // Comment transitions across Active boundary adjust post.comments_count with zero floor
    $service->adjustCountersForStatusChange($comment, BlogContentStatus::PendingModeration, BlogContentStatus::Active);
    expect($post->fresh()?->comments_count)->toBe(1);

    $service->adjustCountersForStatusChange($comment, BlogContentStatus::Active, BlogContentStatus::Flagged);
    expect($post->fresh()?->comments_count)->toBe(0);

    $service->decrementCounterForTarget('comment', $comment->id);
    expect($post->fresh()?->comments_count)->toBe(0);

    // Comment first approval awards comment_approved once
    $commentFirst = $service->firstApprovalReputationInput($comment, BlogContentStatus::PendingModeration, BlogContentStatus::Active, true);
    $commentSecond = $service->firstApprovalReputationInput($comment, BlogContentStatus::Flagged, BlogContentStatus::Active, false);

    expect($commentFirst)->not->toBeNull()
        ->and($commentFirst?->action)->toBe('comment_approved')
        ->and($commentFirst?->points)->toBe(10)
        ->and($commentFirst?->reference_type)->toBe('comment')
        ->and($commentFirst?->reference_id)->toBe($comment->id)
        ->and($commentSecond)->toBeNull();

    // Draft post never claims post_published even when active
    expect($service->claimFirstPublishReputationInput($post))->toBeNull();

    // Scheduled post never claims post_published
    $scheduledPost = BlogPost::factory()->scheduled()->create(['author_id' => 'post-author']);
    expect($service->claimFirstPublishReputationInput($scheduledPost))->toBeNull();

    // Pending published post never claims post_published until Active
    $pendingPublished = BlogPost::factory()->pending()->create([
        'author_id' => 'post-author',
        'published_at' => now()->subMinute(),
        'first_published_awarded' => false,
    ]);
    expect($service->claimFirstPublishReputationInput($pendingPublished))->toBeNull();

    // Approving pending published post awards post_published atomically once
    $pendingPublished->status = BlogContentStatus::Active;
    $pendingPublished->save();

    $firstClaim = $service->firstApprovalReputationInput($pendingPublished, BlogContentStatus::PendingModeration, BlogContentStatus::Active, true);
    $secondClaim = $service->claimFirstPublishReputationInput($pendingPublished);

    expect($firstClaim)->not->toBeNull()
        ->and($firstClaim?->action)->toBe('post_published')
        ->and($firstClaim?->points)->toBe(50)
        ->and($firstClaim?->reference_type)->toBe('post')
        ->and($firstClaim?->reference_id)->toBe($pendingPublished->id)
        ->and($pendingPublished->fresh()?->first_published_awarded)->toBeTrue()
        ->and($secondClaim)->toBeNull();
});

it('validates featured image ownership and reconciles both featured and inline body images in BlogImageAttachmentService', function (): void {
    $service = app(BlogImageAttachmentService::class);
    $post = BlogPost::factory()->create(['author_id' => 'author-1']);
    $otherPost = BlogPost::factory()->create(['author_id' => 'author-2']);

    $featured = BlogImage::factory()->create(['user_id' => 'author-1']);
    $inline = BlogImage::factory()->create(['user_id' => 'author-1']);
    $otherUserImg = BlogImage::factory()->create(['user_id' => 'author-2']);
    $attachedElsewhere = BlogImage::factory()->create([
        'user_id' => 'author-1',
        'imageable_type' => 'post',
        'imageable_id' => $otherPost->id,
    ]);

    expect(fn () => $service->validateFeaturedImage(999999, 'author-1'))
        ->toThrow(BlogContentNotFoundException::class)
        ->and(fn () => $service->validateFeaturedImage($otherUserImg->id, 'author-1', $post->id))
        ->toThrow(BlogImageException::class)
        ->and(fn () => $service->validateFeaturedImage($attachedElsewhere->id, 'author-1', $post->id))
        ->toThrow(BlogImageException::class);

    $service->validateFeaturedImage($featured->id, 'author-1', $post->id);
    $service->syncForPost(
        postId: $post->id,
        body: "![inline](/{$inline->directory}/120.webp) and ![hijack](/{$otherUserImg->directory}/120.webp)",
        featuredImageId: $featured->id,
        uploaderId: 'author-1',
    );

    expect($featured->fresh()?->imageable_type)->toBe('post')
        ->and($featured->fresh()?->imageable_id)->toBe($post->id)
        ->and($inline->fresh()?->imageable_type)->toBe('post')
        ->and($inline->fresh()?->imageable_id)->toBe($post->id)
        ->and($otherUserImg->fresh()?->imageable_id)->toBeNull();

    // Another editor can preserve the post's already-attached featured image while removing inline image
    $service->validateFeaturedImage($featured->id, 'editor-2', $post->id);
    $service->syncForPost($post->id, 'Body without inline image.', $featured->id, 'editor-2');

    expect($featured->fresh()?->imageable_id)->toBe($post->id)
        ->and($inline->fresh()?->imageable_type)->toBeNull()
        ->and($inline->fresh()?->imageable_id)->toBeNull();
});

it('records circular slug redirects without stale loops and forgets entity redirects in BlogSlugRedirectService', function (): void {
    $service = app(BlogSlugRedirectService::class);

    $service->recordSlugChange(BlogSlugEntityType::Post, 10, null, 'slug-a');
    expect(BlogSlugRedirect::query()->count())->toBe(0);

    $service->recordSlugChange(BlogSlugEntityType::Post, 10, 'slug-a', 'slug-b');
    $service->recordSlugChange(BlogSlugEntityType::Post, 10, 'slug-b', 'slug-a');

    blogDatabaseMissing('blog_slug_redirects', ['entity_type' => 'post', 'old_slug' => 'slug-a']);
    blogDatabaseHas('blog_slug_redirects', ['entity_type' => 'post', 'entity_id' => 10, 'old_slug' => 'slug-b']);

    $service->recordSlugChange(BlogSlugEntityType::Category, 3, 'cat-1', 'cat-2');
    $service->recordSlugChange(BlogSlugEntityType::Post, 11, 'other-1', 'other-2');

    $service->forgetForEntity(BlogSlugEntityType::Category, 3);
    blogDatabaseMissing('blog_slug_redirects', ['entity_type' => 'category', 'entity_id' => 3]);

    $service->forgetForEntities(BlogSlugEntityType::Post, [10, 11]);
    blogDatabaseMissing('blog_slug_redirects', ['entity_type' => 'post', 'entity_id' => 10]);
    blogDatabaseMissing('blog_slug_redirects', ['entity_type' => 'post', 'entity_id' => 11]);
});

it('snapshots and purges polymorphic records and deletes stored images post-commit in BlogContentCleanupService', function (): void {
    $cleanup = app(BlogContentCleanupService::class);
    $images = app(Images::class);

    $category = BlogCategory::factory()->create();
    $post = BlogPost::factory()->create(['category_id' => $category->id]);
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);

    $stored = $images->store(serviceTestPngBytes(), 'image');
    $imageRecord = BlogImage::create([
        'user_id' => $post->author_id,
        'disk' => $stored->disk,
        'directory' => $stored->directory,
        'preset' => $stored->preset,
        'width' => $stored->width,
        'height' => $stored->height,
        'imageable_type' => 'post',
        'imageable_id' => $post->id,
    ]);

    BlogReaction::factory()->create(['reactable_type' => 'post', 'reactable_id' => $post->id]);
    BlogReaction::factory()->bookmark()->create(['reactable_type' => 'comment', 'reactable_id' => $comment->id]);
    BlogFlag::factory()->create(['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => BlogFlagReason::Spam]);
    BlogFlag::factory()->create(['flaggable_type' => 'comment', 'flaggable_id' => $comment->id, 'reason' => BlogFlagReason::Spam]);

    $snapshot = $cleanup->snapshotForCategory($category);
    expect($snapshot)->toBe(['posts' => [$post->id], 'comments' => [$comment->id]]);

    // Rollback preserves disk image files and DB rows
    try {
        DB::transaction(function () use ($cleanup, $snapshot): void {
            $cleanup->purgeTargets($snapshot);

            throw new RuntimeException('Abort cleanup');
        });
    } catch (RuntimeException) {
    }

    expect(BlogImage::query()->find($imageRecord->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$stored->directory}/{$stored->width}.webp"))->toBeTrue();

    // Commit deletes reactions, flags, BlogImage rows, and stored disk directory
    DB::transaction(static fn () => $cleanup->purgeTargets($snapshot));

    expect(BlogImage::query()->find($imageRecord->id))->toBeNull()
        ->and(BlogReaction::query()->count())->toBe(0)
        ->and(BlogFlag::query()->count())->toBe(0)
        ->and(Storage::disk('public')->exists("{$stored->directory}/{$stored->width}.webp"))->toBeFalse();
});
