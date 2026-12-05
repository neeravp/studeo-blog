<?php

declare(strict_types=1);

use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Queries\GetPopularBlogPostsQuery;
use Studeo\Blog\Queries\GetRelatedBlogPostsQuery;
use Studeo\Blog\Queries\GetTrendingBlogPostsQuery;
use Studeo\Blog\Queries\SearchBlogPostsQuery;
use Studeo\Blog\Tests\Support\RecordingAuthorResolver;

afterEach(function (): void {
    config()->set('blog.search.trending_gravity_decay', 1.5);
    config()->set('blog.search.popular_views_weight', 0.1);
});

it('retrieves popular publicly visible posts ordered by likes then views with single-batch authors', function (): void {
    $resolver = new RecordingAuthorResolver([
        'u1' => new BlogAuthorData('u1', 'User One'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $cat = BlogCategory::factory()->create();
    $top = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'slug' => 'top', 'likes_count' => 30, 'views_count' => 10]);
    $tieMoreViews = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'slug' => 'tie-views', 'likes_count' => 15, 'views_count' => 500]);
    $tieFewerViews = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'slug' => 'tie-low', 'likes_count' => 15, 'views_count' => 20]);
    BlogPost::factory()->draft()->create(['category_id' => $cat->id, 'likes_count' => 999, 'views_count' => 9999]);
    BlogPost::factory()->pending()->create(['category_id' => $cat->id, 'likes_count' => 999, 'views_count' => 9999]);

    $popular = app(GetPopularBlogPostsQuery::class)(limit: 2);

    expect($popular->pluck('slug')->all())->toBe([$top->slug, $tieMoreViews->slug])
        ->and($popular->pluck('slug')->all())->not->toContain($tieFewerViews->slug)
        ->and($resolver->singleCalls)->toBe(0)
        ->and($resolver->batchCalls)->toBe(1);
});

it('ranks trending posts with Carbon v3 safe age decay within 30 days and honors search config weights', function (): void {
    $resolver = new RecordingAuthorResolver([
        'u1' => new BlogAuthorData('u1', 'User One'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    config()->set('blog.search.trending_gravity_decay', 1.5);
    config()->set('blog.search.popular_views_weight', 0.1);

    $cat = BlogCategory::factory()->create();

    $recentEngaged = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => 'u1',
        'slug' => 'recent-engaged',
        'published_at' => now()->subHours(2),
        'likes_count' => 10,
        'comments_count' => 4,
        'views_count' => 100,
    ]);
    $olderSameStats = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => 'u1',
        'slug' => 'older-same-stats',
        'published_at' => now()->subDays(12),
        'likes_count' => 10,
        'comments_count' => 4,
        'views_count' => 100,
    ]);
    $staleBeyondWindow = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => 'u1',
        'slug' => 'stale-post',
        'published_at' => now()->subDays(40),
        'likes_count' => 5000,
        'comments_count' => 200,
        'views_count' => 100000,
    ]);
    BlogPost::factory()->scheduled()->create([
        'category_id' => $cat->id,
        'likes_count' => 9999,
    ]);

    $trending = app(GetTrendingBlogPostsQuery::class)(limit: 5);

    expect($trending->pluck('slug')->all())->toBe([$recentEngaged->slug, $olderSameStats->slug])
        ->and($trending->pluck('slug')->all())->not->toContain($staleBeyondWindow->slug)
        ->and($resolver->singleCalls)->toBe(0)
        ->and($resolver->batchCalls)->toBe(1);
});

it('retrieves related publicly visible posts by category or shared tags excluding the current post', function (): void {
    $catMain = BlogCategory::factory()->create();
    $catOther = BlogCategory::factory()->create();
    $disabledCat = BlogCategory::factory()->disabled()->create();
    $tagA = BlogTag::factory()->create(['slug' => 'tag-a']);
    $tagB = BlogTag::factory()->create(['slug' => 'tag-b']);

    $current = BlogPost::factory()->create(['category_id' => $catMain->id, 'slug' => 'current']);
    $current->tags()->attach($tagA->id);

    $sameCategory = BlogPost::factory()->create(['category_id' => $catMain->id, 'slug' => 'same-cat', 'published_at' => now()->subHour()]);
    $sharedTagOtherCat = BlogPost::factory()->create(['category_id' => $catOther->id, 'slug' => 'shared-tag', 'published_at' => now()->subMinutes(10)]);
    $sharedTagOtherCat->tags()->attach($tagA->id);

    $unrelated = BlogPost::factory()->create(['category_id' => $catOther->id, 'slug' => 'unrelated']);
    $unrelated->tags()->attach($tagB->id);

    $hiddenDraft = BlogPost::factory()->draft()->create(['category_id' => $catMain->id, 'slug' => 'hidden-draft']);
    $hiddenDisabledCat = BlogPost::factory()->create(['category_id' => $disabledCat->id, 'slug' => 'hidden-cat']);
    $hiddenDisabledCat->tags()->attach($tagA->id);

    $related = app(GetRelatedBlogPostsQuery::class)($current, limit: 4);

    expect($related->pluck('slug')->all())->toBe([$sharedTagOtherCat->slug, $sameCategory->slug])
        ->and($related->pluck('slug')->all())->not->toContain($current->slug, $unrelated->slug, $hiddenDraft->slug, $hiddenDisabledCat->slug);
});

it('searches publicly visible posts across title, excerpt, body, tags, and active comments while escaping LIKE wildcards', function (): void {
    $resolver = new RecordingAuthorResolver([
        'u1' => new BlogAuthorData('u1', 'Author One'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $cat = BlogCategory::factory()->create();
    $laravelTag = BlogTag::factory()->create(['name' => 'LaravelZero', 'slug' => 'laravel-zero']);

    $byTitle = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'title' => 'Mastering QueryTuning', 'slug' => 'by-title', 'published_at' => now()->subMinutes(1)]);
    $byExcerpt = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'excerpt' => 'Special ExcerptMarker here', 'slug' => 'by-excerpt', 'published_at' => now()->subMinutes(2)]);
    $byBody = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'body' => 'Achieving 100% coverage with foo_bar and wow! markers.', 'slug' => 'by-body', 'published_at' => now()->subMinutes(3)]);
    $byTag = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'slug' => 'by-tag', 'published_at' => now()->subMinutes(4)]);
    $byTag->tags()->attach($laravelTag->id);
    $byComment = BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'u1', 'slug' => 'by-comment', 'published_at' => now()->subMinutes(5)]);
    BlogComment::factory()->create(['post_id' => $byComment->id, 'body' => 'Insightful CommentToken note']);

    // Distractors and non-public entries
    BlogPost::factory()->create(['category_id' => $cat->id, 'body' => 'Achieving 1000 coverage and fooXbar without bang.', 'slug' => 'distractor']);
    $hiddenPendingCommentPost = BlogPost::factory()->create(['category_id' => $cat->id, 'slug' => 'hidden-comment-post']);
    BlogComment::factory()->pending()->create(['post_id' => $hiddenPendingCommentPost->id, 'body' => 'SecretCommentToken']);
    BlogPost::factory()->draft()->create(['category_id' => $cat->id, 'title' => 'QueryTuning Draft']);

    $search = app(SearchBlogPostsQuery::class);

    expect($search('   ')->total())->toBe(0)
        ->and($resolver->batchCalls)->toBe(0)
        ->and(collect($search('querytuning')->items())->pluck('slug')->all())->toBe([$byTitle->slug])
        ->and(collect($search('excerptmarker')->items())->pluck('slug')->all())->toBe([$byExcerpt->slug])
        ->and(collect($search('laravelzero')->items())->pluck('slug')->all())->toBe([$byTag->slug])
        ->and(collect($search('commenttoken')->items())->pluck('slug')->all())->toBe([$byComment->slug])
        ->and(collect($search('100%')->items())->pluck('slug')->all())->toBe([$byBody->slug])
        ->and(collect($search('foo_bar')->items())->pluck('slug')->all())->toBe([$byBody->slug])
        ->and(collect($search('wow!')->items())->pluck('slug')->all())->toBe([$byBody->slug])
        ->and($search('SecretCommentToken')->total())->toBe(0)
        ->and($resolver->singleCalls)->toBe(0);
});
