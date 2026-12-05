<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Studeo\Blog\Data\BlogCategoryInput;
use Studeo\Blog\Data\BlogCommentInput;
use Studeo\Blog\Data\BlogFlagInput;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Data\BlogReactionInput;
use Studeo\Blog\Data\BlogReactionResultData;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Data\BlogTagInput;
use Studeo\Blog\Data\BlogUploadedImageData;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Support\InputData;
use Studeo\Blog\Support\OutputData;

it('enforces InputData contract and protected constructor on all Cycle 2 input DTOs', function (): void {
    $inputClasses = [
        BlogCategoryInput::class,
        BlogTagInput::class,
        BlogPostInput::class,
        BlogCommentInput::class,
        BlogReactionInput::class,
        BlogFlagInput::class,
        BlogReputationPointInput::class,
    ];

    foreach ($inputClasses as $class) {
        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue()
            ->and($reflection->isSubclassOf(InputData::class))->toBeTrue()
            ->and($reflection->hasMethod('rules'))->toBeFalse()
            ->and($constructor)->not->toBeNull()
            ->and($constructor?->isProtected())->toBeTrue();
    }
});

it('hydrates category, tag, comment, reaction, flag and reputation input DTOs from validated payloads', function (): void {
    $category = BlogCategoryInput::fromValidated(['name' => 'Engineering']);
    $categoryFull = BlogCategoryInput::fromValidated([
        'name' => 'Engineering',
        'slug' => 'eng',
        'description' => 'Deep dives',
        'order' => '3',
    ]);

    expect($category->name)->toBe('Engineering')
        ->and($category->slug)->toBeNull()
        ->and($category->description)->toBeNull()
        ->and($category->order)->toBe(0)
        ->and($categoryFull->slug)->toBe('eng')
        ->and($categoryFull->description)->toBe('Deep dives')
        ->and($categoryFull->order)->toBe(3);

    $tag = BlogTagInput::fromValidated(['name' => 'Laravel']);
    $tagFull = BlogTagInput::fromValidated(['name' => 'Laravel', 'slug' => 'laravel-php']);

    expect($tag->name)->toBe('Laravel')
        ->and($tag->slug)->toBeNull()
        ->and($tagFull->slug)->toBe('laravel-php');

    $commentDefault = BlogCommentInput::fromValidated([
        'post_id' => '12',
        'author_id' => 'user-1',
        'body' => 'Nice writeup.',
        'status' => '',
    ]);
    $commentExplicit = BlogCommentInput::fromValidated([
        'post_id' => 12,
        'author_id' => 'user-1',
        'body' => 'Moderated.',
        'status' => BlogContentStatus::PendingModeration,
    ]);
    $commentStringStatus = BlogCommentInput::fromValidated([
        'post_id' => 12,
        'author_id' => 'user-1',
        'body' => 'Flagged.',
        'status' => 'flagged',
    ]);

    expect($commentDefault->post_id)->toBe(12)
        ->and($commentDefault->status)->toBe(BlogContentStatus::Active)
        ->and($commentExplicit->status)->toBe(BlogContentStatus::PendingModeration)
        ->and($commentStringStatus->status)->toBe('flagged');

    $reaction = BlogReactionInput::fromValidated([
        'user_id' => 'user-2',
        'reactable_type' => 'post',
        'reactable_id' => '44',
        'type' => BlogReactionType::Bookmark,
    ]);
    $reactionString = BlogReactionInput::fromValidated([
        'user_id' => 'user-2',
        'reactable_type' => 'comment',
        'reactable_id' => 7,
        'type' => 'like',
    ]);

    expect($reaction->reactable_id)->toBe(44)
        ->and($reaction->type)->toBe(BlogReactionType::Bookmark)
        ->and($reactionString->type)->toBe('like');

    $flag = BlogFlagInput::fromValidated([
        'user_id' => 'user-3',
        'flaggable_type' => 'post',
        'flaggable_id' => '19',
        'reason' => BlogFlagReason::Spam,
    ]);
    $flagFull = BlogFlagInput::fromValidated([
        'user_id' => 'user-3',
        'flaggable_type' => 'comment',
        'flaggable_id' => 8,
        'reason' => 'harassment',
        'notes' => 'Abusive language',
    ]);

    expect($flag->flaggable_id)->toBe(19)
        ->and($flag->reason)->toBe(BlogFlagReason::Spam)
        ->and($flag->notes)->toBeNull()
        ->and($flagFull->reason)->toBe('harassment')
        ->and($flagFull->notes)->toBe('Abusive language');

    $rep = BlogReputationPointInput::fromValidated([
        'user_id' => 'author-1',
        'points' => '50',
        'action' => 'post_published',
    ]);
    $repFull = BlogReputationPointInput::fromValidated([
        'user_id' => 'author-1',
        'points' => -50,
        'action' => 'post_deleted',
        'reference_type' => 'post',
        'reference_id' => '9',
        'actor_id' => 'mod-1',
        'is_reversal' => true,
    ]);

    expect($rep->points)->toBe(50)
        ->and($rep->reference_type)->toBeNull()
        ->and($rep->reference_id)->toBeNull()
        ->and($rep->actor_id)->toBeNull()
        ->and($rep->is_reversal)->toBeFalse()
        ->and($repFull->reference_type)->toBe('post')
        ->and($repFull->reference_id)->toBe(9)
        ->and($repFull->actor_id)->toBe('mod-1')
        ->and($repFull->is_reversal)->toBeTrue();
});

it('parses BlogPostInput published_at across DateTimeInterface, string, blank, and null values and filters non-string tags', function (): void {
    $carbon = Carbon::parse('2026-11-22 10:15:00');
    $immutable = CarbonImmutable::parse('2026-12-01 08:30:00');

    $fromCarbon = BlogPostInput::fromValidated([
        'category_id' => '5',
        'author_id' => 'author-1',
        'title' => 'Carbon Post',
        'body' => 'Body content.',
        'published_at' => $carbon,
        'featured_image_id' => '11',
        'tags' => ['php', 42, null, 'laravel'],
        'is_pinned' => 1,
        'is_locked' => true,
    ]);

    $fromImmutable = BlogPostInput::fromValidated([
        'category_id' => 5,
        'author_id' => 'author-1',
        'title' => 'Immutable Post',
        'body' => 'Body content.',
        'published_at' => $immutable,
        'tags' => 'not-an-array',
    ]);

    $fromString = BlogPostInput::fromValidated([
        'category_id' => 5,
        'author_id' => 'author-1',
        'title' => 'String Post',
        'body' => 'Body content.',
        'published_at' => '2026-11-25 14:00:00',
    ]);

    $fromBlank = BlogPostInput::fromValidated([
        'category_id' => 5,
        'author_id' => 'author-1',
        'title' => 'Blank Date Post',
        'body' => 'Body content.',
        'published_at' => '   ',
    ]);

    $fromNull = BlogPostInput::fromValidated([
        'category_id' => 5,
        'author_id' => 'author-1',
        'title' => 'Draft Post',
        'body' => 'Body content.',
    ]);

    expect($fromCarbon->category_id)->toBe(5)
        ->and($fromCarbon->featured_image_id)->toBe(11)
        ->and($fromCarbon->published_at)->toBeInstanceOf(Carbon::class)
        ->and($fromCarbon->published_at?->toIso8601String())->toBe($carbon->toIso8601String())
        ->and($fromCarbon->tags)->toBe(['php', 'laravel'])
        ->and($fromCarbon->is_pinned)->toBeTrue()
        ->and($fromCarbon->is_locked)->toBeTrue()
        ->and($fromImmutable->published_at)->toBeInstanceOf(Carbon::class)
        ->and($fromImmutable->published_at?->toIso8601String())->toBe($immutable->toIso8601String())
        ->and($fromImmutable->tags)->toBe([])
        ->and($fromString->published_at)->toBeInstanceOf(Carbon::class)
        ->and($fromString->published_at?->toDateTimeString())->toBe('2026-11-25 14:00:00')
        ->and($fromBlank->published_at)->toBeNull()
        ->and($fromNull->published_at)->toBeNull()
        ->and($fromNull->slug)->toBeNull()
        ->and($fromNull->excerpt)->toBeNull()
        ->and($fromNull->featured_image_id)->toBeNull()
        ->and($fromNull->is_pinned)->toBeFalse()
        ->and($fromNull->is_locked)->toBeFalse();
});

it('implements Cycle 2 output DTOs extending OutputData with snake_case serialization and model hydration', function (): void {
    foreach ([BlogReactionResultData::class, BlogUploadedImageData::class] as $class) {
        $reflection = new ReflectionClass($class);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue()
            ->and($reflection->isSubclassOf(OutputData::class))->toBeTrue();
    }

    $reaction = new BlogReaction([
        'user_id' => 'user-1',
        'reactable_type' => 'post',
        'reactable_id' => 4,
        'scope' => 'vote',
        'type' => BlogReactionType::Like,
    ]);
    $reactionResult = new BlogReactionResultData(action: 'added', reaction: $reaction);

    expect($reactionResult->toArray())->toMatchArray([
        'action' => 'added',
    ])
        ->and($reactionResult->toArray()['reaction'])->toBeArray()
        ->and((new BlogReactionResultData(action: 'removed'))->toArray())->toBe([
            'action' => 'removed',
            'reaction' => null,
        ]);

    $image = new BlogImage([
        'user_id' => 'author-1',
        'disk' => 'public',
        'directory' => 'images/abc-120',
        'preset' => 'image',
        'width' => 120,
        'height' => 90,
    ]);
    $image->id = 77;

    $uploaded = BlogUploadedImageData::fromModel(
        image: $image,
        url: 'https://cdn.example.test/images/abc-120/120.webp',
        srcset: 'https://cdn.example.test/images/abc-120/120.webp 120w',
    );

    expect($uploaded->toArray())->toBe([
        'id' => 77,
        'directory' => 'images/abc-120',
        'url' => 'https://cdn.example.test/images/abc-120/120.webp',
        'srcset' => 'https://cdn.example.test/images/abc-120/120.webp 120w',
        'width' => 120,
        'height' => 90,
        'preset' => 'image',
    ]);
});
