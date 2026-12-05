<?php

declare(strict_types=1);

namespace Studeo\Blog\Rules;

final class ImageRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'image' => ['required', 'file'],
        ];
    }
}
