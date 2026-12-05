<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Events\BlogCategoryDeleted;
use Studeo\Blog\Events\BlogCategoryEnabledToggled;
use Studeo\Blog\Events\BlogCategoryPinned;
use Studeo\Blog\Events\BlogCategorySaved;
use Studeo\Blog\Events\BlogCommentCreated;
use Studeo\Blog\Events\BlogCommentDeleted;
use Studeo\Blog\Events\BlogCommentUpdated;
use Studeo\Blog\Events\BlogContentFlagged;
use Studeo\Blog\Events\BlogContentModerated;
use Studeo\Blog\Events\BlogImageUploaded;
use Studeo\Blog\Events\BlogPostCreated;
use Studeo\Blog\Events\BlogPostDeleted;
use Studeo\Blog\Events\BlogPostEnabledToggled;
use Studeo\Blog\Events\BlogPostLocked;
use Studeo\Blog\Events\BlogPostPinned;
use Studeo\Blog\Events\BlogPostPublished;
use Studeo\Blog\Events\BlogPostUnpublished;
use Studeo\Blog\Events\BlogPostUpdated;
use Studeo\Blog\Events\BlogReactionToggled;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Events\BlogTagDeleted;
use Studeo\Blog\Events\BlogTagSaved;
use Studeo\Blog\Events\BlogUserSuspended;
use Studeo\Blog\Events\BlogUserUnsuspended;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\BlogException;
use Studeo\Blog\Exceptions\BlogImageException;
use Studeo\Blog\Exceptions\DuplicateFlagException;
use Studeo\Blog\Exceptions\PostLockedException;
use Studeo\Blog\Exceptions\SelfReactionNotAllowedException;
use Studeo\Blog\Exceptions\UnsupportedTargetTypeException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Rules\CategoryRules;
use Studeo\Blog\Rules\CommentRules;
use Studeo\Blog\Rules\CustomAbilityRules;
use Studeo\Blog\Rules\FlagRules;
use Studeo\Blog\Rules\ImageRules;
use Studeo\Blog\Rules\PostRules;
use Studeo\Blog\Rules\ReactionRules;
use Studeo\Blog\Rules\ReputationPointRules;
use Studeo\Blog\Rules\SuspensionRules;
use Studeo\Blog\Rules\TagRules;
use Studeo\Images\Rejection;

it('exposes format-only Rules without database exists or unique constraints', function (): void {
    $ruleClasses = [
        CategoryRules::class,
        TagRules::class,
        PostRules::class,
        CommentRules::class,
        ReactionRules::class,
        FlagRules::class,
        ReputationPointRules::class,
        SuspensionRules::class,
        CustomAbilityRules::class,
        ImageRules::class,
    ];

    foreach ($ruleClasses as $ruleClass) {
        $rules = $ruleClass::rules();
        expect($rules)->toBeArray();
        expect($rules)->not->toBeEmpty();

        foreach ($rules as $fieldRules) {
            foreach ($fieldRules as $rule) {
                expect($rule)->not->toBeInstanceOf(Exists::class)
                    ->and($rule)->not->toBeInstanceOf(Unique::class);

                if (is_string($rule)) {
                    expect($rule)->not->toContain('exists:')
                        ->and($rule)->not->toContain('unique:');
                }
            }
        }
    }

    expect(Validator::make([
        'name' => 'Engineering',
        'slug' => 'engineering-2026',
        'description' => 'Notes',
        'order' => 0,
    ], CategoryRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'name' => 'Engineering',
            'slug' => 'Invalid--Slug',
        ], CategoryRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'name' => 'Laravel',
        'slug' => 'laravel',
    ], TagRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'name' => 'Laravel',
            'slug' => '-bad-',
        ], TagRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'category_id' => 1,
        'author_id' => 'author-uuid-1',
        'title' => 'First Post',
        'body' => 'Markdown content',
        'slug' => 'first-post',
        'excerpt' => null,
        'featured_image_id' => 2,
        'published_at' => '2026-11-22 12:00:00',
        'tags' => ['laravel', 'php'],
        'is_pinned' => false,
        'is_locked' => false,
    ], PostRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'category_id' => 1,
            'author_id' => str_repeat('a', 37),
            'title' => 'Bad Post',
            'body' => 'Body',
            'published_at' => 'not-a-date',
        ], PostRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'post_id' => 1,
        'author_id' => 'author-1',
        'body' => 'Nice post',
        'status' => BlogContentStatus::Active->value,
    ], CommentRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'post_id' => 0,
            'author_id' => 'author-1',
            'body' => 'Bad comment',
        ], CommentRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'user_id' => 'user-1',
        'reactable_type' => 'post',
        'reactable_id' => 1,
        'type' => BlogReactionType::Like->value,
    ], ReactionRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'user_id' => 'user-1',
            'reactable_type' => 'answer',
            'reactable_id' => 1,
            'type' => BlogReactionType::Like->value,
        ], ReactionRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'user_id' => 'user-1',
        'flaggable_type' => 'comment',
        'flaggable_id' => 1,
        'reason' => BlogFlagReason::Spam->value,
        'notes' => 'Repeated links',
    ], FlagRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'user_id' => 'user-1',
            'flaggable_type' => 'thread',
            'flaggable_id' => 1,
            'reason' => BlogFlagReason::Spam->value,
        ], FlagRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'user_id' => 'user-1',
        'points' => -50,
        'action' => 'post_deleted_reversal',
        'reference_type' => 'post',
        'reference_id' => 1,
        'actor_id' => 'mod-1',
        'is_reversal' => true,
    ], ReputationPointRules::rules())->passes())->toBeTrue();

    expect(Validator::make([
        'user_id' => 'user-1',
        'reason' => 'Spamming comments',
        'suspended_until' => '2026-12-01 00:00:00',
    ], SuspensionRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'user_id' => 'user-1',
            'reason' => 'Spamming comments',
            'suspended_until' => 'invalid-date',
        ], SuspensionRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'key' => 'app.blog.feature_x',
        'label' => 'Feature X',
        'description' => null,
        'enabled' => true,
    ], CustomAbilityRules::rules())->passes())->toBeTrue()
        ->and(Validator::make([
            'key' => 'app.forum.feature_x',
            'label' => 'Wrong Package',
            'enabled' => true,
        ], CustomAbilityRules::rules())->fails())->toBeTrue();

    expect(Validator::make([
        'image' => UploadedFile::fake()->image('cover.jpg'),
    ], ImageRules::rules())->passes())->toBeTrue();
});

it('defines abstract BlogException and typed final domain exception subclasses', function (): void {
    $baseReflection = new ReflectionClass(BlogException::class);

    expect($baseReflection->isAbstract())->toBeTrue()
        ->and($baseReflection->isSubclassOf(DomainException::class))->toBeTrue();

    $subclasses = [
        BlogContentNotFoundException::class,
        BlogImageException::class,
        DuplicateFlagException::class,
        PostLockedException::class,
        SelfReactionNotAllowedException::class,
        UnsupportedTargetTypeException::class,
        UserSuspendedException::class,
    ];

    foreach ($subclasses as $subclass) {
        $reflection = new ReflectionClass($subclass);
        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isSubclassOf(BlogException::class))->toBeTrue();
    }

    expect(BlogContentNotFoundException::category()->getMessage())->toContain('category')
        ->and(BlogContentNotFoundException::tag()->getMessage())->toContain('tag')
        ->and(BlogContentNotFoundException::post()->getMessage())->toContain('post')
        ->and(BlogContentNotFoundException::comment()->getMessage())->toContain('comment')
        ->and(BlogContentNotFoundException::image()->getMessage())->toContain('image')
        ->and(BlogContentNotFoundException::reactable('post', 7)->getMessage())->toContain('post #7')
        ->and(BlogContentNotFoundException::flaggable('comment', 9)->getMessage())->toContain('comment #9')
        ->and(BlogImageException::uploadsDisabled()->getMessage())->toContain('disabled')
        ->and(BlogImageException::storageFailed('disk full')->getMessage())->toContain('disk full')
        ->and(BlogImageException::notOwned()->getMessage())->toContain('owner')
        ->and(DuplicateFlagException::alreadyFlagged()->getMessage())->toContain('flagged')
        ->and(PostLockedException::forComments()->getMessage())->toContain('locked')
        ->and(PostLockedException::forCommentEdits()->getMessage())->toContain('locked')
        ->and(SelfReactionNotAllowedException::forVote()->getMessage())->toContain('own')
        ->and(UnsupportedTargetTypeException::reactable('thread')->getMessage())->toContain('thread')
        ->and(UnsupportedTargetTypeException::flaggable('answer')->getMessage())->toContain('answer')
        ->and(UnsupportedTargetTypeException::moderatable('tag')->getMessage())->toContain('tag')
        ->and(UserSuspendedException::forReason('Spam')->getMessage())->toContain('Spam');

    foreach (Rejection::cases() as $rejection) {
        expect(BlogImageException::rejected($rejection))->toBeInstanceOf(BlogImageException::class);
    }
});

it('defines all 24 domain Events as final readonly classes with scalar or enum payloads only', function (): void {
    $events = [
        new BlogCategorySaved(1, 'eng', 'actor-1', true),
        new BlogCategoryDeleted(1, 'eng', 'actor-1'),
        new BlogCategoryPinned(1, 'actor-1', true),
        new BlogCategoryEnabledToggled(1, 'actor-1', false),
        new BlogTagSaved(2, 'laravel', 'actor-1', true),
        new BlogTagDeleted(2, 'laravel', 'actor-1'),
        new BlogPostCreated(3, 1, 'author-1', BlogContentStatus::Active, '2026-11-22T12:00:00Z'),
        new BlogPostUpdated(3, 1, 'actor-1', BlogContentStatus::PendingModeration),
        new BlogPostDeleted(3, 1, 'author-1', 'actor-1'),
        new BlogPostPublished(3, 'actor-1', '2026-11-22T12:00:00Z'),
        new BlogPostUnpublished(3, 'actor-1'),
        new BlogPostPinned(3, 'actor-1', true),
        new BlogPostLocked(3, 'actor-1', true),
        new BlogPostEnabledToggled(3, 'actor-1', false),
        new BlogCommentCreated(4, 3, 'author-2', BlogContentStatus::Active),
        new BlogCommentUpdated(4, 3, 'actor-2', BlogContentStatus::Flagged),
        new BlogCommentDeleted(4, 3, 'author-2', 'actor-1'),
        new BlogReactionToggled('user-1', 'post', 3, BlogReactionType::Like, 'vote', 'added'),
        new BlogReputationAwarded(5, 'author-1', 'user-1', 5, 'like_received', 'post', 3),
        new BlogContentFlagged(6, 'user-1', 'post', 3, BlogFlagReason::Spam, false),
        new BlogContentModerated('post', 3, 3, 'mod-1', BlogContentStatus::PendingModeration, BlogContentStatus::Active),
        new BlogUserSuspended(7, 'user-2', 'mod-1', 'Abuse', null),
        new BlogUserUnsuspended('user-2', 'mod-1'),
        new BlogImageUploaded(8, 'author-1', 'images/ulid-120', 'image', 120, 90),
    ];

    expect($events)->toHaveCount(24);

    foreach ($events as $event) {
        $reflection = new ReflectionClass($event);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue();

        foreach ($reflection->getProperties() as $property) {
            $type = $property->getType();
            expect($type)->toBeInstanceOf(ReflectionNamedType::class);

            if ($type instanceof ReflectionNamedType) {
                $typeName = $type->getName();
                $isAllowed = in_array($typeName, ['int', 'string', 'bool', 'float'], true)
                    || is_subclass_of($typeName, BackedEnum::class);

                expect($isAllowed)->toBeTrue("Unsupported non-scalar/non-enum event property type [{$typeName}] on {$reflection->getName()}::\${$property->getName()}");
            }
        }
    }
});
