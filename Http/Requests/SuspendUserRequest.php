<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Blog\Rules\SuspensionRules;

final class SuspendUserRequest extends FormRequest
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
        return SuspensionRules::rules();
    }
}
