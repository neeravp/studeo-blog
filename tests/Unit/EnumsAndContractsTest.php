<?php

declare(strict_types=1);

use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Contracts\BlogReactableContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\NullBlogAuthorResolver;
use Studeo\Blog\Support\DenyAllBlogAuthorizer;
use Studeo\Blog\Support\OutputData;

it('defines the exact 25 canonical BlogAbility cases and identifiers from D-B06', function (): void {
    $expected = [
        'CategoryCreate' => 'blog.category.create',
        'CategoryUpdate' => 'blog.category.update',
        'CategoryDelete' => 'blog.category.delete',
        'CategoryPin' => 'blog.category.pin',
        'CategoryEnable' => 'blog.category.enable',
        'TagCreate' => 'blog.tag.create',
        'TagUpdate' => 'blog.tag.update',
        'TagDelete' => 'blog.tag.delete',
        'PostCreate' => 'blog.post.create',
        'PostUpdate' => 'blog.post.update',
        'PostDelete' => 'blog.post.delete',
        'PostPublish' => 'blog.post.publish',
        'PostPin' => 'blog.post.pin',
        'PostLock' => 'blog.post.lock',
        'PostEnable' => 'blog.post.enable',
        'PostReact' => 'blog.post.react',
        'PostFlag' => 'blog.post.flag',
        'PostModerate' => 'blog.post.moderate',
        'CommentCreate' => 'blog.comment.create',
        'CommentUpdate' => 'blog.comment.update',
        'CommentDelete' => 'blog.comment.delete',
        'CommentReact' => 'blog.comment.react',
        'CommentFlag' => 'blog.comment.flag',
        'CommentModerate' => 'blog.comment.moderate',
        'UserSuspend' => 'blog.user.suspend',
    ];

    $actual = [];
    foreach (BlogAbility::cases() as $case) {
        $actual[$case->name] = $case->value;
    }

    expect($actual)->toBe($expected)
        ->and(BlogAbility::cases())->toHaveCount(25);
});

it('defines BlogContentStatus, BlogReactionType, BlogFlagReason, and BlogSlugEntityType enums with labels and scopes', function (): void {
    expect(array_column(BlogContentStatus::cases(), 'value'))
        ->toBe(['active', 'pending_moderation', 'flagged', 'spam'])
        ->and(BlogContentStatus::Active->label())->toBe('Active')
        ->and(BlogContentStatus::PendingModeration->label())->toBe('Pending Moderation')
        ->and(BlogContentStatus::Flagged->label())->toBe('Flagged')
        ->and(BlogContentStatus::Spam->label())->toBe('Spam')
        ->and(BlogContentStatus::labels())->toBe([
            'active' => 'Active',
            'pending_moderation' => 'Pending Moderation',
            'flagged' => 'Flagged',
            'spam' => 'Spam',
        ]);

    expect(array_column(BlogReactionType::cases(), 'value'))
        ->toBe(['like', 'dislike', 'bookmark'])
        ->and(BlogReactionType::Like->scope())->toBe('vote')
        ->and(BlogReactionType::Dislike->scope())->toBe('vote')
        ->and(BlogReactionType::Bookmark->scope())->toBe('bookmark')
        ->and(BlogReactionType::labels())->toBe([
            'like' => 'Like',
            'dislike' => 'Dislike',
            'bookmark' => 'Bookmark',
        ]);

    expect(array_column(BlogFlagReason::cases(), 'value'))
        ->toBe(['spam', 'inappropriate', 'harassment', 'off_topic'])
        ->and(BlogFlagReason::labels())->toBe([
            'spam' => 'Spam or Advertising',
            'inappropriate' => 'Inappropriate Content',
            'harassment' => 'Harassment or Abuse',
            'off_topic' => 'Off-Topic Discussion',
        ]);

    expect(array_column(BlogSlugEntityType::cases(), 'value'))
        ->toBe(['category', 'tag', 'post']);
});

it('defines non-PII BlogAuthorData extending OutputData without an email property', function (): void {
    $reflection = new ReflectionClass(BlogAuthorData::class);
    $properties = array_map(
        static fn (ReflectionProperty $property): string => $property->getName(),
        $reflection->getProperties(),
    );

    expect($reflection->isFinal())->toBeTrue()
        ->and($reflection->isReadOnly())->toBeTrue()
        ->and($reflection->isSubclassOf(OutputData::class))->toBeTrue()
        ->and($properties)->toBe(['id', 'name', 'username', 'avatar_url'])
        ->and($properties)->not->toContain('email');

    $author = new BlogAuthorData(
        id: 'author-uuid-1',
        name: 'Ada Lovelace',
        username: 'ada',
        avatar_url: 'https://example.test/ada.png',
    );

    expect($author->toArray())->toBe([
        'id' => 'author-uuid-1',
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'avatar_url' => 'https://example.test/ada.png',
    ])
        ->and($author->jsonSerialize())->toBe($author->toArray());
});

it('defines authorization, author, actor, markdown, and reactable contracts with safe default implementations', function (): void {
    $contextReflection = new ReflectionClass(BlogAuthorizationContext::class);

    expect($contextReflection->isFinal())->toBeTrue()
        ->and($contextReflection->isReadOnly())->toBeTrue();

    $context = new BlogAuthorizationContext('actor-1', BlogAbility::PostCreate);
    $authorizer = new DenyAllBlogAuthorizer;
    $resolver = new NullBlogAuthorResolver;

    expect($context->actorId)->toBe('actor-1')
        ->and($context->ability)->toBe(BlogAbility::PostCreate)
        ->and($context->subject)->toBeNull()
        ->and($authorizer)->toBeInstanceOf(BlogAuthorizer::class)
        ->and($authorizer->allows($context))->toBeFalse()
        ->and($resolver)->toBeInstanceOf(BlogAuthorContract::class)
        ->and($resolver->resolveAuthor('actor-1'))->toBeNull()
        ->and($resolver->resolveAuthors(['actor-1', 'actor-2']))->toBe([])
        ->and(interface_exists(BlogActorResolver::class))->toBeTrue()
        ->and(interface_exists(BlogMarkdownRenderer::class))->toBeTrue()
        ->and(interface_exists(BlogReactableContract::class))->toBeTrue()
        ->and((new ReflectionClass(BlogPost::class))->implementsInterface(BlogReactableContract::class))->toBeTrue()
        ->and((new ReflectionClass(BlogComment::class))->implementsInterface(BlogReactableContract::class))->toBeTrue();
});
