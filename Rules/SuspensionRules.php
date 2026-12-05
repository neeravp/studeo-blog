<?php

declare(strict_types=1);

namespace Studeo\Blog\Rules;

final class SuspensionRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'user_id' => ['required', 'string', 'max:36'],
            'reason' => ['required', 'string'],
            'suspended_until' => ['nullable', 'date'],
        ];
    }
}
