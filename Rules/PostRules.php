<?php

declare(strict_types=1);

namespace Studeo\Blog\Rules;

final class PostRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'min:1'],
            'author_id' => ['required', 'string', 'max:36'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'excerpt' => ['nullable', 'string'],
            'featured_image_id' => ['nullable', 'integer', 'min:1'],
            'published_at' => ['nullable', 'date'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'is_pinned' => ['nullable', 'boolean'],
            'is_locked' => ['nullable', 'boolean'],
        ];
    }
}
