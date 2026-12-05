<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Studeo\Blog\Support\InputData;
use Studeo\Blog\Support\OutputData;
use Studeo\Blog\Support\PublicAction;

it('defines InputData and OutputData as abstract readonly Arrayable JsonSerializable bases', function (): void {
    foreach ([InputData::class, OutputData::class] as $baseClass) {
        $reflection = new ReflectionClass($baseClass);

        expect($reflection->isAbstract())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue()
            ->and($reflection->implementsInterface(Arrayable::class))->toBeTrue()
            ->and($reflection->implementsInterface(JsonSerializable::class))->toBeTrue();
    }
});

it('preserves public property names and recursively serializes nested Arrayable values on InputData', function (): void {
    $nested = new readonly class('laravel') extends InputData
    {
        public function __construct(public string $tagSlug) {}
    };

    $input = new readonly class('Hello Blog', [$nested], $nested) extends InputData
    {
        /**
         * @param  list<InputData>  $tagItems
         */
        public function __construct(
            public string $postTitle,
            public array $tagItems,
            public InputData $primaryTag,
            protected string $internalNote = 'hidden',
        ) {}
    };

    $expected = [
        'postTitle' => 'Hello Blog',
        'tagItems' => [
            ['tagSlug' => 'laravel'],
        ],
        'primaryTag' => ['tagSlug' => 'laravel'],
    ];

    expect($input->toArray())->toBe($expected)
        ->and(array_key_exists('internalNote', $input->toArray()))->toBeFalse()
        ->and(json_encode($input, JSON_THROW_ON_ERROR))->toBe(json_encode($expected, JSON_THROW_ON_ERROR));
});

it('converts public properties to snake_case and recursively serializes nested OutputData values', function (): void {
    $author = new readonly class('author-1', 'Jane Doe') extends OutputData
    {
        public function __construct(
            public string $id,
            public string $displayName,
        ) {}
    };

    $comment = new readonly class('c-1', 'Great post!') extends OutputData
    {
        public function __construct(
            public string $commentId,
            public string $bodyText,
        ) {}
    };

    $post = new readonly class('post-1', 4, $author, [$comment]) extends OutputData
    {
        /**
         * @param  list<OutputData>  $recentComments
         */
        public function __construct(
            public string $postId,
            public int $readingTimeMinutes,
            public OutputData $authorData,
            public array $recentComments,
            protected string $hiddenSecret = 'do-not-expose',
        ) {}
    };

    $expected = [
        'post_id' => 'post-1',
        'reading_time_minutes' => 4,
        'author_data' => [
            'id' => 'author-1',
            'display_name' => 'Jane Doe',
        ],
        'recent_comments' => [
            [
                'comment_id' => 'c-1',
                'body_text' => 'Great post!',
            ],
        ],
    ];

    expect($post->toArray())->toBe($expected)
        ->and(array_key_exists('hidden_secret', $post->toArray()))->toBeFalse()
        ->and(json_encode($post, JSON_THROW_ON_ERROR))->toBe(json_encode($expected, JSON_THROW_ON_ERROR));
});

it('defines PublicAction as a final readonly class-level attribute with an optional reason', function (): void {
    $reflection = new ReflectionClass(PublicAction::class);
    $attributes = $reflection->getAttributes(Attribute::class);

    expect($reflection->isFinal())->toBeTrue()
        ->and($reflection->isReadOnly())->toBeTrue()
        ->and($attributes)->toHaveCount(1)
        ->and($attributes[0]->newInstance()->flags)->toBe(Attribute::TARGET_CLASS);

    $default = new PublicAction;
    $explicit = new PublicAction('Tracks anonymous view increments');

    expect($default->reason)->toBe('')
        ->and($explicit->reason)->toBe('Tracks anonymous view increments');
});
