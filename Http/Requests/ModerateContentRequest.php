<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Studeo\Blog\Enums\BlogContentStatus;

final class ModerateContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(BlogContentStatus::class)],
        ];
    }
}
