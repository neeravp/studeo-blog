<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Blog\Rules\ImageRules;

final class UploadImageRequest extends FormRequest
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
        return ImageRules::rules();
    }
}
