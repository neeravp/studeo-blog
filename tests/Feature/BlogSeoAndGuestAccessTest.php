<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\UploadBlogImageAction;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogSlugRedirectData;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Services\BlogGuestAccessService;
use Studeo\Blog\Services\BlogSeoService;
use Studeo\Blog\Tests\Support\RecordingAuthorResolver;
use Studeo\Seo\Contracts\OgImageDriver;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Data\ShareCardImageData;
use Studeo\Seo\Enums\RobotsDirective;
use Studeo\Seo\Services\OgImageGenerator;

function seoTestPngBytes(int $width = 160, int $height = 120): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#0f766e'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

afterEach(function (): void {
    config()->set('blog.screens.prefix', '/blog');
    config()->set('blog.guest_access.allow_reading', true);
    config()->set('blog.guest_access.allow_voting', false);
    config()->set('blog.guest_access.allow_posting', false);
    config()->set('blog.seo.base_url', null);
    config()->set('blog.seo.site_name', null);
    config()->set('blog.seo.brand_name', null);
    config()->set('blog.seo.theme', null);
    config()->set('blog.seo.accent_color', null);
    config()->set('blog.seo.fallback_image_url', null);
    config()->set('blog.seo.twitter_site', null);
    config()->set('seo.base_url', null);
    config()->set('seo.site_name', null);
    config()->set('seo.og_images.card.fallback_image_url', null);
});

it('enforces fail-closed BlogGuestAccessService policies for reading, voting, and posting', function (): void {
    $guestAccess = app(BlogGuestAccessService::class);

    config()->set('blog.guest_access.allow_reading', true);
    config()->set('blog.guest_access.allow_voting', true);
    config()->set('blog.guest_access.allow_posting', true);

    expect($guestAccess->allowsGuestReading())->toBeTrue()
        ->and($guestAccess->allowsGuestVoting())->toBeFalse()
        ->and($guestAccess->allowsGuestPosting())->toBeFalse()
        ->and($guestAccess->canRead(null))->toBeTrue()
        ->and($guestAccess->canVote(null))->toBeFalse()
        ->and($guestAccess->canBookmark(null))->toBeFalse()
        ->and($guestAccess->canPost(null))->toBeFalse()
        ->and($guestAccess->canComment(null))->toBeFalse()
        ->and($guestAccess->canInteract('   '))->toBeFalse()
        ->and($guestAccess->canRead('user-1'))->toBeTrue()
        ->and($guestAccess->canVote('user-1'))->toBeTrue()
        ->and($guestAccess->canBookmark('user-1'))->toBeTrue()
        ->and($guestAccess->canPost('user-1'))->toBeTrue()
        ->and($guestAccess->canComment('user-1'))->toBeTrue()
        ->and($guestAccess->canInteract('user-1'))->toBeTrue();

    config()->set('blog.guest_access.allow_reading', false);

    expect($guestAccess->allowsGuestReading())->toBeFalse()
        ->and($guestAccess->canRead(null))->toBeFalse()
        ->and($guestAccess->canRead('user-1'))->toBeTrue();
});

it('normalizes canonical post URLs and share URLs with base URL precedence, prefix, and tracking param stripping', function (): void {
    config()->set('app.url', 'https://app.example.test');
    config()->set('seo.base_url', 'https://seo.example.test');
    config()->set('blog.seo.base_url', 'https://blog.example.test/editorial-root');
    config()->set('blog.screens.prefix', '/articles');

    $cat = BlogCategory::factory()->create();
    $post = BlogPost::factory()->create(['category_id' => $cat->id, 'slug' => 'clean-urls']);
    $service = app(BlogSeoService::class);

    $canonical = $service->canonicalPostUrl($post, ['utm_source' => 'newsletter', 'fbclid' => 'abc', 'gclid' => 'xyz', 'ref' => 'home']);
    $shareComment = $service->postShareUrl($post, commentId: 99, query: ['utm_medium' => 'social']);
    $fromSlug = $service->postShareUrl($post->slug, commentId: 42);

    expect($canonical)->toBe('https://blog.example.test/editorial-root/articles/posts/clean-urls')
        ->and($shareComment)->toBe('https://blog.example.test/editorial-root/articles/posts/clean-urls#comment-99')
        ->and($fromSlug)->toBe('https://blog.example.test/editorial-root/articles/posts/clean-urls#comment-42');

    config()->set('blog.seo.base_url', null);
    expect($service->canonicalPostUrl($post->slug))->toBe('https://seo.example.test/articles/posts/clean-urls');

    config()->set('seo.base_url', null);
    config()->set('blog.screens.prefix', '/');
    expect($service->canonicalPostUrl($post->slug))->toBe('https://app.example.test/posts/clean-urls');
});

it('builds public post SeoMetaData with BlogPosting JSON-LD, BreadcrumbList, excerpt override, and XSS-safe serialization', function (): void {
    config()->set('app.url', 'https://example.test');
    config()->set('blog.seo.site_name', 'Studeo Blog');
    config()->set('blog.seo.twitter_site', '@studeoblog');

    $resolver = new RecordingAuthorResolver([
        'p-author' => new BlogAuthorData('p-author', 'Alice <Editor>', 'alice'),
    ]);
    app()->instance(BlogAuthorContract::class, $resolver);

    $cat = BlogCategory::factory()->create(['name' => 'Architecture', 'slug' => 'architecture']);
    $tag = BlogTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);
    $post = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => 'p-author',
        'title' => 'Designing Headless Packages <script>alert(1)</script>',
        'slug' => 'designing-headless-packages',
        'excerpt' => 'Explicit SEO summary override.',
        'body' => "# Heading\n\nBody text that should not override explicit excerpt.",
    ]);
    $post->tags()->attach($tag->id);
    $post->refresh();

    $service = app(BlogSeoService::class);
    $meta = $service->forPost($post);
    $jsonLdText = $service->serializeJsonLd($meta);

    expect($meta)->toBeInstanceOf(SeoMetaData::class)
        ->and($meta->isPublic)->toBeTrue()
        ->and($meta->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($meta->canonicalUrl)->toBe('https://example.test/blog/posts/designing-headless-packages')
        ->and($meta->description)->toBe('Explicit SEO summary override.')
        ->and($meta->openGraph?->type)->toBe('article')
        ->and($meta->openGraph?->siteName)->toBe('Studeo Blog')
        ->and($meta->openGraph?->articleTags)->toBe(['Laravel'])
        ->and($meta->twitter?->site)->toBe('@studeoblog')
        ->and($meta->twitter?->creator)->toBe('@alice')
        ->and($resolver->singleCalls)->toBe(0)
        ->and($resolver->batchCalls)->toBe(1)
        ->and($meta->jsonLd)->toHaveCount(2);

    $blogPosting = $meta->jsonLd[0];
    $breadcrumbs = $meta->jsonLd[1];

    expect($blogPosting['@type'])->toBe('BlogPosting')
        ->and($blogPosting['headline'])->toBe('Designing Headless Packages <script>alert(1)</script>')
        ->and($blogPosting['description'])->toBe('Explicit SEO summary override.')
        ->and($blogPosting['author']['name'])->toBe('Alice <Editor>')
        ->and($blogPosting['author'])->not->toHaveKey('email')
        ->and($blogPosting['publisher']['name'])->toBe('Studeo Blog')
        ->and($blogPosting['keywords'])->toBe(['Laravel'])
        ->and($breadcrumbs['@type'])->toBe('BreadcrumbList')
        ->and($breadcrumbs['itemListElement'])->toHaveCount(3)
        ->and($jsonLdText)->toBeString()
        ->and($jsonLdText)->toContain('\u003Cscript\u003E')
        ->and($jsonLdText)->not->toContain('<script>');
});

it('prioritizes post featured_image_id over OG generation and falls back cleanly when absent', function (): void {
    Storage::fake('public');
    config()->set('app.url', 'https://example.test');
    config()->set('seo.og_images.directory', 'seo/og');
    config()->set('blog.seo.fallback_image_url', 'https://cdn.example.test/blog-fallback.png');

    $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true);
    $spyDriver = new class((string) $validPng) implements OgImageDriver
    {
        public int $calls = 0;

        public function __construct(private readonly string $png) {}

        public function renderPng(string $html, int $width = 1200, int $height = 630): string
        {
            $this->calls++;

            return $this->png;
        }
    };

    app()->instance(OgImageDriver::class, $spyDriver);
    app()->forgetInstance(OgImageGenerator::class);

    $cat = BlogCategory::factory()->create();
    $uploaded = app(UploadBlogImageAction::class)(seoTestPngBytes(160, 120), 'author-1');
    $featuredPost = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'featured_image_id' => $uploaded->id,
        'slug' => 'featured-post',
        'body' => 'Fallback **markdown** description for body excerpt.',
    ]);
    $textOnlyPost = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'featured_image_id' => null,
        'slug' => 'text-only-post',
        'body' => 'Generated OG card body.',
    ]);

    $service = app(BlogSeoService::class);
    $featuredMeta = $service->forPost($featuredPost);
    expect($featuredMeta->description)->toBe('Fallback markdown description for body excerpt.')
        ->and($featuredMeta->openGraph?->imageUrl)->toBe($uploaded->url)
        ->and($featuredMeta->twitter?->card)->toBe('summary_large_image')
        ->and($featuredMeta->shareCard?->imageUrl)->toBe($uploaded->url)
        ->and($featuredMeta->jsonLd[0]['image'])->toBe($uploaded->url)
        ->and($spyDriver->calls)->toBe(0);

    $firstOg = $service->forPost($textOnlyPost);
    $secondOg = $service->forPost($textOnlyPost);
    $ogFiles = Storage::disk('public')->allFiles('seo/og');

    expect($spyDriver->calls)->toBe(1)
        ->and($ogFiles)->toHaveCount(1)
        ->and($ogFiles[0])->toMatch('/\Aseo\/og\/[a-f0-9]{64}\.png\z/')
        ->and($firstOg->openGraph?->imageUrl)->toBe($secondOg->openGraph?->imageUrl)
        ->and($firstOg->openGraph?->imageUrl)->not->toBe('https://cdn.example.test/blog-fallback.png');
});

it('builds post and comment share cards and normalizes listing, search, redirect, and auth screen metadata', function (): void {
    config()->set('app.url', 'https://example.test');
    config()->set('blog.seo.brand_name', 'Studeo Journal');
    config()->set('blog.seo.fallback_image_url', 'https://cdn.example.test/fallback.png');

    $cat = BlogCategory::factory()->create(['name' => 'Engineering', 'slug' => 'engineering', 'description' => 'Deep dives']);
    $tag = BlogTag::factory()->create(['name' => 'Testing', 'slug' => 'testing']);
    $post = BlogPost::factory()->create(['category_id' => $cat->id, 'slug' => 'share-me', 'comments_count' => 1, 'likes_count' => 8, 'views_count' => 55]);
    $activeComment = BlogComment::factory()->create(['post_id' => $post->id, 'body' => 'Active **comment** excerpt.']);
    $pendingComment = BlogComment::factory()->pending()->create(['post_id' => $post->id, 'body' => 'Secret pending comment']);
    $otherPost = BlogPost::factory()->create(['category_id' => $cat->id]);
    $foreignComment = BlogComment::factory()->create(['post_id' => $otherPost->id]);

    $service = app(BlogSeoService::class);
    $postCard = $service->forPostShareCard($post);
    $commentCard = $service->forPostShareCard($post, commentId: $activeComment->id);
    $pendingCard = $service->forPostShareCard($post, commentId: $pendingComment->id);
    $foreignCard = $service->forPostShareCard($post, commentId: $foreignComment->id);

    expect($postCard)->toBeInstanceOf(ShareCardData::class)
        ->and($postCard->isPublic)->toBeTrue()
        ->and($postCard->eyebrow)->toBe('Engineering')
        ->and($postCard->stats)->toBe(['comments' => 1, 'likes' => 8, 'views' => 55])
        ->and($postCard->imageUrl)->toBe('https://cdn.example.test/fallback.png')
        ->and($postCard->imagePayload)->toBeInstanceOf(ShareCardImageData::class)
        ->and($commentCard->isPublic)->toBeTrue()
        ->and($commentCard->shareUrl)->toBe("https://example.test/blog/posts/share-me#comment-{$activeComment->id}")
        ->and($commentCard->excerpt)->toBe('Active comment excerpt.')
        ->and($pendingCard->isPublic)->toBeFalse()
        ->and($pendingCard->excerpt)->toBeNull()
        ->and($foreignCard->isPublic)->toBeFalse();

    $cleanIndex = $service->forIndex(['page' => '1', 'sort' => 'latest', 'utm_source' => 'x']);
    $pagedIndex = $service->forIndex(['page' => '2']);
    $filteredCat = $service->forCategory($cat, ['sort' => 'popular']);
    $cleanTag = $service->forTag($tag, ['page' => '1']);
    $weeklyLeaderboard = $service->forLeaderboard(['period' => 'week']);
    $search = $service->forSearch();
    $draftsScreen = $service->forScreen('drafts');
    $redirectUrl = $service->canonicalUrlForRedirect(new BlogSlugRedirectData(
        BlogSlugEntityType::Post,
        $post->id,
        'old-slug',
        'share-me',
        '/blog/posts/share-me',
    ));

    expect($cleanIndex->canonicalUrl)->toBe('https://example.test/blog')
        ->and($cleanIndex->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($pagedIndex->canonicalUrl)->toBe('https://example.test/blog?page=2')
        ->and($filteredCat->robots)->toBe(RobotsDirective::NoIndexFollow)
        ->and($filteredCat->jsonLd)->toHaveCount(2)
        ->and($cleanTag->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($weeklyLeaderboard->robots)->toBe(RobotsDirective::NoIndexFollow)
        ->and($search->robots)->toBe(RobotsDirective::NoIndexNoFollow)
        ->and($search->jsonLd)->toBe([])
        ->and($draftsScreen->isPublic)->toBeFalse()
        ->and($draftsScreen->robots)->toBe(RobotsDirective::NoIndexNoFollow)
        ->and($redirectUrl)->toBe('https://example.test/blog/posts/share-me');
});

it('fails closed across private guest settings, disabled categories/posts, drafts, scheduled, and non-active posts without OG or author leaks', function (): void {
    Storage::fake('public');
    config()->set('app.url', 'https://example.test');
    config()->set('blog.seo.fallback_image_url', 'https://cdn.example.test/should-not-leak.png');

    $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true);
    $spyDriver = new class((string) $validPng) implements OgImageDriver
    {
        public int $calls = 0;

        public function __construct(private readonly string $png) {}

        public function renderPng(string $html, int $width = 1200, int $height = 630): string
        {
            $this->calls++;

            return $this->png;
        }
    };
    $spyAuthors = new RecordingAuthorResolver([
        'secret-author' => new BlogAuthorData('secret-author', 'Secret Author'),
    ]);

    app()->instance(OgImageDriver::class, $spyDriver);
    app()->forgetInstance(OgImageGenerator::class);
    app()->instance(BlogAuthorContract::class, $spyAuthors);

    $service = app(BlogSeoService::class);
    $enabledCat = BlogCategory::factory()->create(['is_enabled' => true]);
    $disabledCat = BlogCategory::factory()->disabled()->create();
    $tag = BlogTag::factory()->create();

    $draft = BlogPost::factory()->draft()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author', 'title' => 'Secret Draft']);
    $scheduled = BlogPost::factory()->scheduled()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author', 'title' => 'Secret Scheduled']);
    $disabled = BlogPost::factory()->disabled()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author', 'title' => 'Secret Disabled']);
    $pending = BlogPost::factory()->pending()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author', 'title' => 'Secret Pending']);
    $flagged = BlogPost::factory()->flagged()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author', 'title' => 'Secret Flagged']);
    $spam = BlogPost::factory()->spam()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author', 'title' => 'Secret Spam']);
    $hiddenCatPost = BlogPost::factory()->create(['category_id' => $disabledCat->id, 'author_id' => 'secret-author', 'title' => 'Hidden Cat Post']);

    foreach ([
        $service->forPost($draft),
        $service->forPost($scheduled),
        $service->forPost($disabled),
        $service->forPost($pending),
        $service->forPost($flagged),
        $service->forPost($spam),
        $service->forPost($hiddenCatPost),
        $service->forCategory($disabledCat),
    ] as $meta) {
        expect($meta->isPublic)->toBeFalse()
            ->and($meta->robots)->toBe(RobotsDirective::NoIndexNoFollow)
            ->and($meta->title)->toBeNull()
            ->and($meta->description)->toBeNull()
            ->and($meta->openGraph)->toBeNull()
            ->and($meta->twitter)->toBeNull()
            ->and($meta->shareCard)->toBeNull()
            ->and($meta->jsonLd)->toBe([])
            ->and($service->serializeJsonLd($meta))->toBeNull();
    }

    $publicPost = BlogPost::factory()->create(['category_id' => $enabledCat->id, 'author_id' => 'secret-author']);
    config()->set('blog.guest_access.allow_reading', false);

    foreach ([
        $service->forPost($publicPost),
        $service->forIndex(),
        $service->forCategory($enabledCat),
        $service->forTag($tag),
        $service->forLeaderboard(),
        $service->forSearch(),
        $service->forScreen('index'),
    ] as $meta) {
        expect($meta->isPublic)->toBeFalse()
            ->and($meta->robots)->toBe(RobotsDirective::NoIndexNoFollow)
            ->and($meta->title)->toBeNull()
            ->and($meta->shareCard)->toBeNull()
            ->and($meta->jsonLd)->toBe([]);
    }

    $blockedCard = $service->forPostShareCard($publicPost);

    expect($blockedCard->isPublic)->toBeFalse()
        ->and($blockedCard->title)->toBeNull()
        ->and($blockedCard->author)->toBeNull()
        ->and($blockedCard->imageUrl)->toBeNull()
        ->and($spyDriver->calls)->toBe(0)
        ->and($spyAuthors->singleCalls)->toBe(0)
        ->and($spyAuthors->batchCalls)->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});
