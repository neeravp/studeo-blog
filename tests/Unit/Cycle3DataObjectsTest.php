<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogBookmarkData;
use Studeo\Blog\Data\BlogCategoryData;
use Studeo\Blog\Data\BlogCommentData;
use Studeo\Blog\Data\BlogLeaderboardData;
use Studeo\Blog\Data\BlogModerationFlagData;
use Studeo\Blog\Data\BlogModerationItemData;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Data\BlogPostDetailData;
use Studeo\Blog\Data\BlogReputationEntryData;
use Studeo\Blog\Data\BlogSlugRedirectData;
use Studeo\Blog\Data\BlogTagData;
use Studeo\Blog\Data\BlogUserSuspensionData;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Support\BlogReadingTime;
use Studeo\Blog\Support\BlogSeoConfig;
use Studeo\Blog\Support\OutputData;

afterEach(function (): void {
    config()->set('blog.screens.prefix', '/blog');
    config()->set('blog.seo.base_url', null);
    config()->set('blog.seo.site_name', null);
    config()->set('blog.seo.brand_name', null);
    config()->set('blog.seo.theme', null);
    config()->set('blog.seo.accent_color', null);
    config()->set('blog.seo.fallback_image_url', null);
    config()->set('blog.seo.twitter_site', null);
    config()->set('seo.site_name', null);
    config()->set('seo.og_images.card.fallback_image_url', null);
});

it('defines all Cycle 3 output DTOs as final readonly OutputData subclasses with recursive snake_case serialization', function (): void {
    $dtoClasses = [
        BlogCategoryData::class,
        BlogTagData::class,
        BlogPostData::class,
        BlogPostDetailData::class,
        BlogCommentData::class,
        BlogModerationFlagData::class,
        BlogModerationItemData::class,
        BlogBookmarkData::class,
        BlogReputationEntryData::class,
        BlogLeaderboardData::class,
        BlogSlugRedirectData::class,
        BlogUserSuspensionData::class,
    ];

    foreach ($dtoClasses as $class) {
        $reflection = new ReflectionClass($class);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue()
            ->and($reflection->isSubclassOf(OutputData::class))->toBeTrue();
    }

    $author = new BlogAuthorData(id: 'user-1', name: 'Jane Doe', username: 'janedoe');
    $comment = new BlogCommentData(
        post_id: 5,
        author_id: 'user-1',
        body: 'Great article!',
        id: 12,
        body_html: '<p>Great article!</p>',
        author: $author,
        viewer_vote: BlogReactionType::Like,
        viewer_bookmarked: true,
    );
    $category = new BlogCategory(['name' => 'Engineering', 'slug' => 'engineering', 'order' => 2, 'is_pinned' => true, 'is_enabled' => true]);
    $category->id = 4;
    $tag = new BlogTag(['name' => 'Laravel', 'slug' => 'laravel']);
    $tag->id = 9;
    $post = new BlogPost([
        'category_id' => 4,
        'author_id' => 'user-1',
        'title' => 'Structured Post',
        'slug' => 'structured-post',
        'excerpt' => 'Short summary',
        'body' => 'Body words here.',
        'status' => BlogContentStatus::Active,
        'is_enabled' => true,
    ]);
    $post->id = 5;
    $post->setRelation('category', $category);
    $post->setRelation('tags', collect([$tag]));

    $detail = BlogPostDetailData::fromModel(
        post: $post,
        bodyHtml: '<p>Body words here.</p>',
        author: $author,
        comments: [$comment],
        featuredImageUrl: 'https://cdn.example.test/images/cover-640.webp',
        featuredImageSrcset: 'https://cdn.example.test/images/cover-640.webp 640w',
        viewerVote: BlogReactionType::Like,
        viewerBookmarked: true,
    );

    $serialized = $detail->toArray();

    expect($serialized['reading_time_minutes'])->toBe(1)
        ->and($serialized['category_name'])->toBe('Engineering')
        ->and($serialized['category_slug'])->toBe('engineering')
        ->and($serialized['tags'])->toBe(['Laravel'])
        ->and($serialized['featured_image_url'])->toBe('https://cdn.example.test/images/cover-640.webp')
        ->and($serialized['author'])->toBe([
            'id' => 'user-1',
            'name' => 'Jane Doe',
            'username' => 'janedoe',
            'avatar_url' => null,
        ])
        ->and($serialized['comments'][0]['author']['username'])->toBe('janedoe')
        ->and($serialized['comments'][0]['viewer_bookmarked'])->toBeTrue()
        ->and(json_encode($detail, JSON_THROW_ON_ERROR))->toContain('"reading_time_minutes":1');

    $flag = new BlogFlag([
        'user_id' => 'mod-1',
        'flaggable_type' => 'post',
        'flaggable_id' => 5,
        'reason' => BlogFlagReason::Inappropriate,
        'notes' => 'Needs review',
    ]);
    $flag->id = 31;
    $flagDto = BlogModerationFlagData::fromModel($flag);
    $modItem = BlogModerationItemData::fromPost($post, '<p>Body</p>', [$flagDto], $author);

    expect($modItem->toArray()['flags'][0]['reason'])->toBe(BlogFlagReason::Inappropriate)
        ->and($modItem->unresolved_flags_count)->toBe(1);

    $ledger = new BlogReputationLedger([
        'user_id' => 'user-1',
        'actor_id' => 'actor-2',
        'points' => 50,
        'action' => 'post_published',
        'reference_type' => 'post',
        'reference_id' => 5,
    ]);
    $ledger->id = 41;

    $suspension = new BlogUserSuspension(['user_id' => 'user-9', 'reason' => 'Spam']);
    $suspension->id = 8;

    $suspensionDto = BlogUserSuspensionData::fromModel($suspension, new BlogAuthorData(id: 'user-9', name: 'Suspended User'));

    expect(BlogCategoryData::fromModel($category)->slug)->toBe('engineering')
        ->and(BlogTagData::fromModel($tag)->name)->toBe('Laravel')
        ->and(BlogReputationEntryData::fromModel($ledger, $author)->actor?->name)->toBe('Jane Doe')
        ->and((new BlogLeaderboardData('user-1', 120, 4, $author))->toArray()['total_points'])->toBe(120)
        ->and((new BlogSlugRedirectData(BlogSlugEntityType::Post, 5, 'old', 'structured-post', '/blog/posts/structured-post'))->status_code)->toBe(301)
        ->and($suspensionDto->user_id)->toBe('user-9')
        ->and($suspensionDto->user?->id)->toBe('user-9');
});

it('estimates reading_time_minutes accurately across word thresholds, stripped URLs/HTML, and Unicode text', function (): void {
    $words = static fn (int $count): string => implode(' ', array_fill(0, $count, 'word'));

    $markdownWithNoise = '<div class="callout-wrapper-with-many-classes">Hello</div> '
        .'![cover alt](https://cdn.example.test/images/ulid-1234/one/two/three/four/five/1280.webp) '
        .'[read more](https://example.test/a/b/c/d/e/f/g/h/i/j/k) '
        ."café naïve don't well-known";

    expect(BlogReadingTime::estimate(''))->toBe(1)
        ->and(BlogReadingTime::estimate('   '))->toBe(1)
        ->and(BlogReadingTime::estimate($words(1)))->toBe(1)
        ->and(BlogReadingTime::estimate($words(200)))->toBe(1)
        ->and(BlogReadingTime::estimate($words(201)))->toBe(2)
        ->and(BlogReadingTime::estimate($words(450)))->toBe(3)
        ->and(BlogReadingTime::estimate($markdownWithNoise))->toBe(1);
});

it('prevents lazy loading on BlogPostData and enforces eager-load guards on detail, moderation, and bookmark DTOs', function (): void {
    $category = BlogCategory::factory()->create();
    $post = BlogPost::factory()->create([
        'category_id' => $category->id,
        'body' => implode(' ', array_fill(0, 250, 'token')),
    ]);
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);
    $reaction = BlogReaction::factory()->bookmark()->create([
        'reactable_type' => 'comment',
        'reactable_id' => $comment->id,
    ]);

    $freshPost = BlogPost::query()->findOrFail($post->id);
    $freshComment = BlogComment::query()->findOrFail($comment->id);

    Model::preventLazyLoading(true);

    try {
        $postDto = BlogPostData::fromModel(
            post: $freshPost,
            bodyHtml: '<p>Body</p>',
            featuredImageUrl: 'https://cdn.example.test/img.webp',
            featuredImageSrcset: 'https://cdn.example.test/img.webp 640w',
            viewerVote: BlogReactionType::Dislike,
            viewerBookmarked: true,
        );

        expect($postDto->reading_time_minutes)->toBe(2)
            ->and($postDto->category_name)->toBeNull()
            ->and($postDto->category_slug)->toBeNull()
            ->and($postDto->tags)->toBe([])
            ->and($postDto->featured_image_url)->toBe('https://cdn.example.test/img.webp')
            ->and($postDto->viewer_vote)->toBe(BlogReactionType::Dislike)
            ->and($postDto->viewer_bookmarked)->toBeTrue();

        expect(fn () => BlogPostDetailData::fromModel($freshPost))
            ->toThrow(InvalidArgumentException::class);

        expect(fn () => BlogModerationItemData::fromComment($freshComment, '<p>c</p>', [], null))
            ->toThrow(InvalidArgumentException::class);

        expect(fn () => BlogBookmarkData::fromComment($reaction, $freshComment, '<p>c</p>', null))
            ->toThrow(InvalidArgumentException::class);
    } finally {
        Model::preventLazyLoading(false);
    }
});

it('resolves BlogSeoConfig precedence, safe screen prefixes, all 13 screen paths, and public screen flags', function (): void {
    config()->set('seo.site_name', 'Root Site');
    config()->set('seo.og_images.card.fallback_image_url', 'https://cdn.example.test/seo-fallback.png');
    config()->set('blog.seo.base_url', 'https://blog.example.test');
    config()->set('blog.seo.site_name', 'Studeo Blog');
    config()->set('blog.seo.brand_name', 'Studeo Editorial');
    config()->set('blog.seo.theme', 'light');
    config()->set('blog.seo.accent_color', '#2563eb');
    config()->set('blog.seo.fallback_image_url', 'https://cdn.example.test/blog-fallback.png');
    config()->set('blog.seo.twitter_site', '@studeoblog');

    $seoConfig = app(BlogSeoConfig::class);

    expect($seoConfig->baseUrl())->toBe('https://blog.example.test')
        ->and($seoConfig->baseUrl('https://override.example.test'))->toBe('https://override.example.test')
        ->and($seoConfig->siteName())->toBe('Studeo Blog')
        ->and($seoConfig->brandName())->toBe('Studeo Editorial')
        ->and($seoConfig->theme())->toBe('light')
        ->and($seoConfig->accentColor())->toBe('#2563eb')
        ->and($seoConfig->fallbackImageUrl())->toBe('https://cdn.example.test/blog-fallback.png')
        ->and($seoConfig->twitterSite())->toBe('@studeoblog');

    config()->set('blog.seo.site_name', '  ');
    config()->set('blog.seo.brand_name', null);
    config()->set('blog.seo.fallback_image_url', '');
    expect($seoConfig->siteName())->toBe('Root Site')
        ->and($seoConfig->brandName())->toBeNull()
        ->and($seoConfig->fallbackImageUrl())->toBe('https://cdn.example.test/seo-fallback.png');

    expect($seoConfig->screenPrefix())->toBe('/blog')
        ->and($seoConfig->screenPrefix('/'))->toBe('/')
        ->and($seoConfig->screenPrefix(' //journal/ '))->toBe('/journal');

    expect($seoConfig->screenPath('index'))->toBe('/blog')
        ->and($seoConfig->screenPath('category', ['category' => 'eng']))->toBe('/blog/categories/eng')
        ->and($seoConfig->screenPath('tag', ['tag' => 'c++']))->toBe('/blog/tags/c%2B%2B')
        ->and($seoConfig->screenPath('search'))->toBe('/blog/search')
        ->and($seoConfig->screenPath('post.show', ['post' => 'hello-world'], '/'))->toBe('/posts/hello-world')
        ->and($seoConfig->screenPath('leaderboard'))->toBe('/blog/leaderboard')
        ->and($seoConfig->screenPath('post.create'))->toBe('/blog/posts/create')
        ->and($seoConfig->screenPath('post.edit', ['post' => 'hello-world']))->toBe('/blog/posts/hello-world/edit')
        ->and($seoConfig->screenPath('drafts'))->toBe('/blog/drafts')
        ->and($seoConfig->screenPath('bookmarks'))->toBe('/blog/bookmarks')
        ->and($seoConfig->screenPath('moderation'))->toBe('/blog/moderation')
        ->and($seoConfig->screenPath('categories.manage'))->toBe('/blog/manage/categories')
        ->and($seoConfig->screenPath('tags.manage'))->toBe('/blog/manage/tags');

    foreach (['index', 'category', 'tag', 'search', 'post.show', 'leaderboard'] as $publicKey) {
        expect($seoConfig->isPublicScreen($publicKey))->toBeTrue();
    }

    foreach (['post.create', 'post.edit', 'drafts', 'bookmarks', 'moderation', 'categories.manage', 'tags.manage'] as $authKey) {
        expect($seoConfig->isPublicScreen($authKey))->toBeFalse();
    }

    expect(fn () => $seoConfig->screenPrefix('../evil'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $seoConfig->screenPrefix('/blog?x=1'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $seoConfig->screenPath('post.show', ['post' => '..']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $seoConfig->screenPath('post.show', []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $seoConfig->isPublicScreen('unknown.screen'))->toThrow(InvalidArgumentException::class);
});
