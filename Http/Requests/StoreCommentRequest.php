<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Studeo\Blog\Rules\CommentRules;

final class StoreCommentRequest extends FormRequest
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
        return Arr::except(CommentRules::rules(), ['author_id', 'status']);
    }
}
