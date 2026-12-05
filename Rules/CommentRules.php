<?php

declare(strict_types=1);

namespace Studeo\Blog\Rules;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Studeo\Blog\Enums\BlogContentStatus;

final class CommentRules
{
    /**
     * @return array<string, list<string|Enum>>
     */
    public static function rules(): array
    {
        return [
            'post_id' => ['required', 'integer', 'min:1'],
            'author_id' => ['required', 'string', 'max:36'],
            'body' => ['required', 'string'],
            'status' => ['nullable', Rule::enum(BlogContentStatus::class)],
        ];
    }
}
