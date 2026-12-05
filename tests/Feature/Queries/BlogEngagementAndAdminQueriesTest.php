<?php

declare(strict_types=1);

use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogModerationItemData;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Queries\GetActiveSuspensionsQuery;
use Studeo\Blog\Queries\GetBlogLeaderboardQuery;
use Studeo\Blog\Queries\GetPendingModerationQueueQuery;
use Studeo\Blog\Queries\GetUserBookmarksQuery;
use Studeo\Blog\Queries\GetUserReputationHistoryQuery;
use Studeo\Blog\Queries\ResolveBlogSlugRedirectQuery;
use Studeo\Blog\Tests\Support\RecordingAuthorResolver;

it('retrieves pending, flagged, and unresolved-flag moderation items across posts and comments with type filters', function (): void {
    $resolver = new RecordingAuthorResolver([
        'p-author' => new BlogAuthorData('p-author', 'Post Author'),
        'c-author' => new BlogAuthorData('c-author', 'Comment Author'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $cat = BlogCategory::factory()->create();

    $pendingPost = BlogPost::factory()->pending()->create([
        'category_id' => $cat->id,
        'author_id' => 'p-author',
        'body' => 'Pending **post** body.',
        'created_at' => now()->subMinutes(5),
    ]);
    $flaggedActiveComment = BlogComment::factory()->create([
        'post_id' => $pendingPost->id,
        'author_id' => 'c-author',
        'body' => 'Active comment with **inline** flag.',
        'created_at' => now()->subMinute(),
    ]);
    BlogFlag::factory()->create([
        'flaggable_type' => 'comment',
        'flaggable_id' => $flaggedActiveComment->id,
        'reason' => BlogFlagReason::Harassment,
    ]);

    // Resolved flags on clean active content or spam without unresolved flags must be excluded
    $cleanPost = BlogPost::factory()->create(['category_id' => $cat->id]);
    BlogFlag::factory()->resolved()->create(['flaggable_type' => 'post', 'flaggable_id' => $cleanPost->id]);
    BlogPost::factory()->spam()->create(['category_id' => $cat->id]);

    $queue = app(GetPendingModerationQueueQuery::class);

    $all = $queue();
    expect($all->total())->toBe(2)
        ->and(collect($all->items())->every(fn (BlogModerationItemData $i): bool => true))->toBeTrue()
        ->and($all->items()[0]->content_type)->toBe('comment')
        ->and($all->items()[0]->content_id)->toBe($flaggedActiveComment->id)
        ->and($all->items()[0]->unresolved_flags_count)->toBe(1)
        ->and($all->items()[0]->body_html)->not->toContain('<p>')
        ->and($all->items()[0]->author?->name)->toBe('Comment Author')
        ->and($all->items()[1]->content_type)->toBe('post')
        ->and($all->items()[1]->content_id)->toBe($pendingPost->id)
        ->and($all->items()[1]->body_html)->toContain('<p>')
        ->and($resolver->singleCalls)->toBe(0);

    expect($queue(type: 'post')->total())->toBe(1)
        ->and($queue(type: 'comment')->total())->toBe(1)
        ->and($queue(type: ['post', 'comment'])->total())->toBe(2)
        ->and($queue(type: [])->total())->toBe(0)
        ->and($queue(type: 'answer')->total())->toBe(0);
});

it('retrieves paginated user bookmarks only for publicly visible posts and active comments', function (): void {
    $resolver = new RecordingAuthorResolver([
        'author-1' => new BlogAuthorData('author-1', 'Alice'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $enabledCat = BlogCategory::factory()->create();
    $disabledCat = BlogCategory::factory()->disabled()->create();

    $visiblePost = BlogPost::factory()->create(['category_id' => $enabledCat->id, 'author_id' => 'author-1', 'title' => 'Visible', 'slug' => 'visible']);
    $visibleComment = BlogComment::factory()->create(['post_id' => $visiblePost->id, 'author_id' => 'author-1', 'body' => 'Saved **comment**']);
    $draftPost = BlogPost::factory()->draft()->create(['category_id' => $enabledCat->id]);
    $scheduledPost = BlogPost::factory()->scheduled()->create(['category_id' => $enabledCat->id]);
    $disabledCatPost = BlogPost::factory()->create(['category_id' => $disabledCat->id]);
    $pendingComment = BlogComment::factory()->pending()->create(['post_id' => $visiblePost->id]);

    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $visiblePost->id, 'created_at' => now()->subMinutes(5)]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'comment', 'reactable_id' => $visibleComment->id, 'created_at' => now()->subMinute()]);
    // Likes, hidden items, and other users' bookmarks must not appear
    BlogReaction::factory()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $visiblePost->id, 'scope' => 'vote']);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $draftPost->id]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $scheduledPost->id]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $disabledCatPost->id]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'comment', 'reactable_id' => $pendingComment->id]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-2', 'reactable_type' => 'post', 'reactable_id' => $visiblePost->id]);

    $bookmarks = app(GetUserBookmarksQuery::class)('viewer-1');

    expect($bookmarks->total())->toBe(2)
        ->and($bookmarks->items()[0]->reactable_type)->toBe('comment')
        ->and($bookmarks->items()[0]->post_slug)->toBe('visible')
        ->and($bookmarks->items()[0]->body_html)->toContain('<strong>comment</strong>')
        ->and($bookmarks->items()[0]->body_html)->not->toContain('<p>')
        ->and($bookmarks->items()[1]->reactable_type)->toBe('post')
        ->and($bookmarks->items()[1]->body_html)->toContain('<p>')
        ->and($resolver->singleCalls)->toBe(0)
        ->and($resolver->batchCalls)->toBe(1);
});

it('retrieves paginated reputation history, period leaderboards, and active suspensions with single-batch authors', function (): void {
    $resolver = new RecordingAuthorResolver([
        'u1' => new BlogAuthorData('u1', 'Alice'),
        'u2' => new BlogAuthorData('u2', 'Bob'),
        'mod' => new BlogAuthorData('mod', 'Moderator'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    BlogReputationLedger::factory()->create(['user_id' => 'u1', 'actor_id' => 'mod', 'points' => 50, 'created_at' => now()->subDays(2)]);
    BlogReputationLedger::factory()->create(['user_id' => 'u1', 'actor_id' => null, 'points' => 10, 'created_at' => now()->subDays(12)]);
    BlogReputationLedger::factory()->create(['user_id' => 'u2', 'actor_id' => 'mod', 'points' => 100, 'created_at' => now()->subDays(45)]);

    $history = app(GetUserReputationHistoryQuery::class)('u1');
    expect($history->total())->toBe(2)
        ->and($history->items()[0]->points)->toBe(50)
        ->and($history->items()[0]->actor?->name)->toBe('Moderator')
        ->and($history->items()[1]->actor)->toBeNull();

    $leaderboard = app(GetBlogLeaderboardQuery::class);
    expect($leaderboard('all_time')->pluck('user_id')->all())->toBe(['u2', 'u1'])
        ->and($leaderboard('month')->pluck('user_id')->all())->toBe(['u1'])
        ->and($leaderboard('week')->pluck('total_points')->all())->toBe([50]);

    BlogUserSuspension::factory()->permanent()->create(['user_id' => 'u1', 'created_at' => now()->subMinute()]);
    BlogUserSuspension::factory()->create(['user_id' => 'u2', 'suspended_until' => now()->addDays(3), 'created_at' => now()]);
    BlogUserSuspension::factory()->expired()->create(['user_id' => 'u3']);

    $suspensions = app(GetActiveSuspensionsQuery::class)();
    expect($suspensions->total())->toBe(2)
        ->and(collect($suspensions->items())->pluck('user_id')->all())->toBe(['u2', 'u1'])
        ->and($suspensions->items()[0]->user?->name)->toBe('Bob')
        ->and($resolver->singleCalls)->toBe(0);
});

it('resolves category, tag, and post slug redirects respecting prefix, visibility, and self-loop guards', function (): void {
    config()->set('blog.screens.prefix', '/journal');

    $cat = BlogCategory::factory()->create(['slug' => 'engineering']);
    $disabledCat = BlogCategory::factory()->disabled()->create(['slug' => 'archived']);
    $tag = BlogTag::factory()->create(['slug' => 'laravel']);
    $pubPost = BlogPost::factory()->create(['category_id' => $cat->id, 'slug' => 'new-post']);
    $draftPost = BlogPost::factory()->draft()->create(['category_id' => $cat->id, 'slug' => 'draft-post']);

    BlogSlugRedirect::factory()->create(['entity_type' => BlogSlugEntityType::Category->value, 'entity_id' => $cat->id, 'old_slug' => 'old-eng']);
    BlogSlugRedirect::factory()->create(['entity_type' => BlogSlugEntityType::Category->value, 'entity_id' => $disabledCat->id, 'old_slug' => 'old-archived']);
    BlogSlugRedirect::factory()->create(['entity_type' => BlogSlugEntityType::Tag->value, 'entity_id' => $tag->id, 'old_slug' => 'old-laravel']);
    BlogSlugRedirect::factory()->create(['entity_type' => BlogSlugEntityType::Post->value, 'entity_id' => $pubPost->id, 'old_slug' => 'old-post']);
    BlogSlugRedirect::factory()->create(['entity_type' => BlogSlugEntityType::Post->value, 'entity_id' => $draftPost->id, 'old_slug' => 'old-draft']);
    BlogSlugRedirect::factory()->create(['entity_type' => BlogSlugEntityType::Post->value, 'entity_id' => $pubPost->id, 'old_slug' => 'new-post']);

    $query = app(ResolveBlogSlugRedirectQuery::class);

    $catRedirect = $query(BlogSlugEntityType::Category, 'old-eng');
    $tagRedirect = $query('tag', 'old-laravel');
    $postRedirect = $query('post', 'old-post');

    expect($catRedirect?->target_path)->toBe('/journal/categories/engineering')
        ->and($catRedirect?->status_code)->toBe(301)
        ->and($tagRedirect?->target_path)->toBe('/journal/tags/laravel')
        ->and($postRedirect?->target_path)->toBe('/journal/posts/new-post')
        ->and($query('category', 'old-archived', onlyPublic: true))->toBeNull()
        ->and($query('category', 'old-archived', onlyPublic: false)?->current_slug)->toBe('archived')
        ->and($query('post', 'old-draft', onlyPublic: true))->toBeNull()
        ->and($query('post', 'old-draft', onlyPublic: false)?->current_slug)->toBe('draft-post')
        ->and($query('post', 'new-post'))->toBeNull()
        ->and($query('unknown', 'old-post'))->toBeNull()
        ->and($query('post', '   '))->toBeNull()
        ->and($query('post', 'non-existent'))->toBeNull();
});
