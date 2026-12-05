<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\UploadBlogImageAction;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogCategoryData;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Data\BlogPostDetailData;
use Studeo\Blog\Data\BlogTagData;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Queries\GetAuthorPostsQuery;
use Studeo\Blog\Queries\GetBlogCategoriesQuery;
use Studeo\Blog\Queries\GetBlogPostBySlugQuery;
use Studeo\Blog\Queries\GetBlogTagsQuery;
use Studeo\Blog\Queries\GetPublishedBlogPostsQuery;
use Studeo\Blog\Tests\Support\RecordingAuthorResolver;

function queryTestPngBytes(int $width = 160, int $height = 120): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#1d4ed8'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

it('lists categories ordered pinned-first with enabled filtering and strictly public posts_count', function (): void {
    $pinned = BlogCategory::factory()->create(['name' => 'Zebra', 'slug' => 'zebra', 'order' => 10, 'is_pinned' => true, 'is_enabled' => true]);
    $alpha = BlogCategory::factory()->create(['name' => 'Alpha', 'slug' => 'alpha', 'order' => 2, 'is_pinned' => false, 'is_enabled' => true]);
    $beta = BlogCategory::factory()->create(['name' => 'Beta', 'slug' => 'beta', 'order' => 2, 'is_pinned' => false, 'is_enabled' => true]);
    $disabled = BlogCategory::factory()->disabled()->create(['name' => 'Hidden', 'slug' => 'hidden', 'order' => 1]);

    BlogPost::factory()->create(['category_id' => $pinned->id]);
    BlogPost::factory()->draft()->create(['category_id' => $pinned->id]);
    BlogPost::factory()->scheduled()->create(['category_id' => $pinned->id]);
    BlogPost::factory()->disabled()->create(['category_id' => $pinned->id]);
    BlogPost::factory()->pending()->create(['category_id' => $pinned->id]);
    BlogPost::factory()->flagged()->create(['category_id' => $pinned->id]);
    BlogPost::factory()->spam()->create(['category_id' => $pinned->id]);

    BlogPost::factory()->count(2)->create(['category_id' => $alpha->id]);
    BlogPost::factory()->create(['category_id' => $disabled->id]);

    $query = app(GetBlogCategoriesQuery::class);
    $enabledOnly = $query();
    $withDisabled = $query(includeDisabled: true);

    expect($enabledOnly)->toHaveCount(3)
        ->and($enabledOnly->every(fn (BlogCategoryData $c): bool => true))->toBeTrue()
        ->and($enabledOnly->pluck('slug')->all())->toBe(['zebra', 'alpha', 'beta'])
        ->and($enabledOnly->pluck('posts_count')->all())->toBe([1, 2, 0])
        ->and($withDisabled)->toHaveCount(4)
        ->and($withDisabled->firstWhere('slug', 'hidden')?->is_enabled)->toBeFalse()
        ->and($withDisabled->firstWhere('slug', 'hidden')?->posts_count)->toBe(0);
});

it('lists tags ordered by publicly visible posts_count descending then name ascending', function (): void {
    $enabledCat = BlogCategory::factory()->create(['is_enabled' => true]);
    $disabledCat = BlogCategory::factory()->disabled()->create();

    $php = BlogTag::factory()->create(['name' => 'PHP', 'slug' => 'php']);
    $laravel = BlogTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);
    $testing = BlogTag::factory()->create(['name' => 'Testing', 'slug' => 'testing']);

    $pub1 = BlogPost::factory()->create(['category_id' => $enabledCat->id]);
    $pub2 = BlogPost::factory()->create(['category_id' => $enabledCat->id]);
    $draft = BlogPost::factory()->draft()->create(['category_id' => $enabledCat->id]);
    $scheduled = BlogPost::factory()->scheduled()->create(['category_id' => $enabledCat->id]);
    $disabledCatPost = BlogPost::factory()->create(['category_id' => $disabledCat->id]);

    $pub1->tags()->attach([$php->id, $laravel->id]);
    $pub2->tags()->attach([$laravel->id]);
    $draft->tags()->attach([$testing->id, $php->id]);
    $scheduled->tags()->attach([$testing->id]);
    $disabledCatPost->tags()->attach([$testing->id]);

    $allTags = app(GetBlogTagsQuery::class)();
    $topTwo = app(GetBlogTagsQuery::class)(limit: 2);

    expect($allTags)->toHaveCount(3)
        ->and($allTags->every(fn (BlogTagData $t): bool => true))->toBeTrue()
        ->and($allTags->pluck('slug')->all())->toBe(['laravel', 'php', 'testing'])
        ->and($allTags->pluck('posts_count')->all())->toBe([2, 1, 0])
        ->and($topTwo->pluck('slug')->all())->toBe(['laravel', 'php']);
});

it('paginates publicly visible posts with filters, sorts, featured images, reading time, and single-batch authors', function (): void {
    Storage::fake('public');

    $resolver = new RecordingAuthorResolver([
        'author-1' => new BlogAuthorData('author-1', 'Alice', 'alice'),
        'author-2' => new BlogAuthorData('author-2', 'Bob', 'bob'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $catA = BlogCategory::factory()->create(['name' => 'News', 'slug' => 'news']);
    $catB = BlogCategory::factory()->create(['name' => 'Guides', 'slug' => 'guides']);
    $disabledCat = BlogCategory::factory()->disabled()->create();
    $tagPhp = BlogTag::factory()->create(['name' => 'PHP', 'slug' => 'php']);

    $image = app(UploadBlogImageAction::class)(queryTestPngBytes(), 'author-1');

    $pinnedOld = BlogPost::factory()->pinned()->create([
        'category_id' => $catA->id,
        'author_id' => 'author-1',
        'slug' => 'pinned-old',
        'body' => '++Underlined++ and **bold** content.',
        'featured_image_id' => $image->id,
        'published_at' => now()->subDays(10),
        'likes_count' => 1,
        'comments_count' => 1,
    ]);
    $popularNew = BlogPost::factory()->create([
        'category_id' => $catA->id,
        'author_id' => 'author-2',
        'slug' => 'popular-new',
        'body' => implode(' ', array_fill(0, 220, 'alpha')),
        'published_at' => now()->subDay(),
        'likes_count' => 50,
        'comments_count' => 2,
    ]);
    $mostCommented = BlogPost::factory()->create([
        'category_id' => $catB->id,
        'author_id' => 'author-1',
        'slug' => 'most-commented',
        'published_at' => now()->subDays(5),
        'likes_count' => 10,
        'comments_count' => 20,
    ]);
    $popularNew->tags()->attach($tagPhp->id);
    $mostCommented->tags()->attach($tagPhp->id);

    // Non-public posts that must never appear
    BlogPost::factory()->draft()->create(['category_id' => $catA->id, 'slug' => 'hidden-draft']);
    BlogPost::factory()->scheduled()->create(['category_id' => $catA->id, 'slug' => 'hidden-scheduled']);
    BlogPost::factory()->disabled()->create(['category_id' => $catA->id, 'slug' => 'hidden-disabled']);
    BlogPost::factory()->pending()->create(['category_id' => $catA->id, 'slug' => 'hidden-pending']);
    BlogPost::factory()->flagged()->create(['category_id' => $catA->id, 'slug' => 'hidden-flagged']);
    BlogPost::factory()->spam()->create(['category_id' => $catA->id, 'slug' => 'hidden-spam']);
    BlogPost::factory()->create(['category_id' => $disabledCat->id, 'slug' => 'hidden-cat-disabled']);

    $query = app(GetPublishedBlogPostsQuery::class);

    $latest = $query();
    expect($latest->total())->toBe(3)
        ->and(collect($latest->items())->every(fn (BlogPostData $p): bool => true))->toBeTrue()
        ->and(collect($latest->items())->pluck('slug')->all())->toBe(['pinned-old', 'popular-new', 'most-commented'])
        ->and($latest->items()[0]->body_html)->toContain('<u>Underlined</u>', '<strong>bold</strong>')
        ->and($latest->items()[0]->featured_image_url)->toContain($image->directory)
        ->and($latest->items()[0]->featured_image_srcset)->toContain('160w')
        ->and($latest->items()[0]->category_name)->toBe('News')
        ->and($latest->items()[0]->author?->name)->toBe('Alice')
        ->and($latest->items()[1]->reading_time_minutes)->toBe(2)
        ->and($resolver->singleCalls)->toBe(0)
        ->and($resolver->batchCalls)->toBe(1);

    expect(collect($query(sort: 'oldest')->items())->pluck('slug')->all())->toBe(['pinned-old', 'most-commented', 'popular-new'])
        ->and(collect($query(sort: 'popular')->items())->pluck('slug')->all())->toBe(['pinned-old', 'popular-new', 'most-commented'])
        ->and(collect($query(sort: 'most_commented')->items())->pluck('slug')->all())->toBe(['pinned-old', 'most-commented', 'popular-new'])
        ->and(collect($query(categoryId: $catB->id)->items())->pluck('slug')->all())->toBe(['most-commented'])
        ->and(collect($query(tagSlug: 'php')->items())->pluck('slug')->all())->toBe(['popular-new', 'most-commented']);

    $pageTwo = $query(perPage: 2, page: 2);
    expect($pageTwo->total())->toBe(3)
        ->and($pageTwo->currentPage())->toBe(2)
        ->and(collect($pageTwo->items())->pluck('slug')->all())->toBe(['most-commented']);

    $emptyResolver = new RecordingAuthorResolver;
    app()->instance(BlogAuthorContract::class, $emptyResolver);
    $emptyPage = app(GetPublishedBlogPostsQuery::class)(categoryId: 999999);
    expect($emptyPage->total())->toBe(0)
        ->and($emptyResolver->batchCalls)->toBe(0);
});

it('loads a publicly visible post detail by slug with active comments, comment sorts, viewer state, and single-batch authors', function (): void {
    $resolver = new RecordingAuthorResolver([
        'post-author' => new BlogAuthorData('post-author', 'Post Author', 'pauthor'),
        'c1-author' => new BlogAuthorData('c1-author', 'Commenter One', 'c1'),
        'c2-author' => new BlogAuthorData('c2-author', 'Commenter Two', 'c2'),
        'hidden-author' => new BlogAuthorData('hidden-author', 'Hidden Author', 'hidden'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $cat = BlogCategory::factory()->create(['name' => 'Tutorials', 'slug' => 'tutorials']);
    $disabledCat = BlogCategory::factory()->disabled()->create();
    $tag = BlogTag::factory()->create(['name' => 'Eloquent', 'slug' => 'eloquent']);

    $post = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => 'post-author',
        'slug' => 'deep-dive',
        'body' => "# Title\n\nBody with ++accent++ text.",
    ]);
    $post->tags()->attach($tag->id);

    // Include dislikes > likes to verify MySQL BIGINT UNSIGNED safe subtraction in PHP sort
    $c1 = BlogComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => 'c1-author',
        'body' => 'First **inline** comment',
        'likes_count' => 1,
        'dislikes_count' => 5,
        'created_at' => now()->subHours(3),
    ]);
    $c2 = BlogComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => 'c2-author',
        'body' => 'Second comment with high votes',
        'likes_count' => 10,
        'dislikes_count' => 1,
        'created_at' => now()->subHour(),
    ]);
    BlogComment::factory()->pending()->create(['post_id' => $post->id, 'author_id' => 'hidden-author', 'body' => 'Hidden pending']);
    BlogComment::factory()->flagged()->create(['post_id' => $post->id, 'author_id' => 'hidden-author', 'body' => 'Hidden flagged']);
    BlogComment::factory()->spam()->create(['post_id' => $post->id, 'author_id' => 'hidden-author', 'body' => 'Hidden spam']);

    BlogReaction::factory()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'scope' => 'vote', 'type' => BlogReactionType::Like]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $post->id]);
    BlogReaction::factory()->create(['user_id' => 'viewer-1', 'reactable_type' => 'comment', 'reactable_id' => $c1->id, 'scope' => 'vote', 'type' => BlogReactionType::Dislike]);
    BlogReaction::factory()->bookmark()->create(['user_id' => 'viewer-1', 'reactable_type' => 'comment', 'reactable_id' => $c2->id]);

    $query = app(GetBlogPostBySlugQuery::class);
    $detail = $query('deep-dive', viewerId: 'viewer-1', commentSort: 'oldest');

    expect($detail)->toBeInstanceOf(BlogPostDetailData::class)
        ->and($detail?->body_html)->toContain('<h1>Title</h1>', '<u>accent</u>')
        ->and($detail?->viewer_vote)->toBe(BlogReactionType::Like)
        ->and($detail?->viewer_bookmarked)->toBeTrue()
        ->and($detail?->comments)->toHaveCount(2)
        ->and($detail?->comments[0]->id)->toBe($c1->id)
        ->and($detail?->comments[0]->body_html)->toContain('<strong>inline</strong>')
        ->and($detail?->comments[0]->body_html)->not->toContain('<p>')
        ->and($detail?->comments[0]->viewer_vote)->toBe(BlogReactionType::Dislike)
        ->and($detail?->comments[0]->viewer_bookmarked)->toBeFalse()
        ->and($detail?->comments[1]->id)->toBe($c2->id)
        ->and($detail?->comments[1]->viewer_vote)->toBeNull()
        ->and($detail?->comments[1]->viewer_bookmarked)->toBeTrue()
        ->and($resolver->singleCalls)->toBe(0)
        ->and($resolver->batchCalls)->toBe(1)
        ->and($resolver->batches[0])->not->toContain('hidden-author');

    $newestDetail = $query('deep-dive', commentSort: 'newest');
    $votesDetail = $query('deep-dive', commentSort: 'votes');

    expect($newestDetail)->not->toBeNull()
        ->and($votesDetail)->not->toBeNull()
        ->and(collect($newestDetail->comments ?? [])->pluck('id')->all())->toBe([$c2->id, $c1->id])
        ->and(collect($votesDetail->comments ?? [])->pluck('id')->all())->toBe([$c2->id, $c1->id]);

    $guestDetail = $query('deep-dive');
    expect($guestDetail?->viewer_vote)->toBeNull()
        ->and($guestDetail?->viewer_bookmarked)->toBeFalse()
        ->and($guestDetail?->comments[0]->viewer_vote)->toBeNull()
        ->and($guestDetail?->comments[1]->viewer_bookmarked)->toBeFalse();

    // Non-public posts must return null
    $draft = BlogPost::factory()->draft()->create(['category_id' => $cat->id]);
    $scheduled = BlogPost::factory()->scheduled()->create(['category_id' => $cat->id]);
    $disabled = BlogPost::factory()->disabled()->create(['category_id' => $cat->id]);
    $pending = BlogPost::factory()->pending()->create(['category_id' => $cat->id]);
    $catDisabledPost = BlogPost::factory()->create(['category_id' => $disabledCat->id]);

    foreach (['missing-slug', $draft->slug, $scheduled->slug, $disabled->slug, $pending->slug, $catDisabledPost->slug] as $hiddenSlug) {
        expect($query($hiddenSlug))->toBeNull();
    }
});

it('retrieves author posts filtered by draft, scheduled, published, all, and unknown state with strict author isolation', function (): void {
    $resolver = new RecordingAuthorResolver([
        'author-1' => new BlogAuthorData('author-1', 'Alice', 'alice'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $cat = BlogCategory::factory()->create();

    $draft = BlogPost::factory()->draft()->create([
        'category_id' => $cat->id,
        'author_id' => 'author-1',
        'slug' => 'my-draft',
        'status' => BlogContentStatus::PendingModeration,
        'is_enabled' => false,
    ]);
    $scheduled = BlogPost::factory()->scheduled()->create([
        'category_id' => $cat->id,
        'author_id' => 'author-1',
        'slug' => 'my-scheduled',
    ]);
    $published = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => 'author-1',
        'slug' => 'my-published',
    ]);
    // Another author's posts must never appear
    BlogPost::factory()->draft()->create(['category_id' => $cat->id, 'author_id' => 'author-2', 'slug' => 'other-draft']);
    BlogPost::factory()->create(['category_id' => $cat->id, 'author_id' => 'author-2', 'slug' => 'other-published']);

    $query = app(GetAuthorPostsQuery::class);

    expect(collect($query('author-1', 'draft')->items())->pluck('slug')->all())->toBe([$draft->slug])
        ->and(collect($query('author-1', 'scheduled')->items())->pluck('slug')->all())->toBe([$scheduled->slug])
        ->and(collect($query('author-1', 'published')->items())->pluck('slug')->all())->toBe([$published->slug])
        ->and($query('author-1', 'all')->total())->toBe(3)
        ->and($query('author-1', 'unknown')->total())->toBe(0)
        ->and($resolver->singleCalls)->toBe(0);
});
