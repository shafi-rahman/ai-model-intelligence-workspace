<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePromptTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:100000'],
            'category' => ['nullable', 'string', 'max:255'],
            'visibility' => ['nullable', Rule::in(['private', 'team', 'organization'])],
            'variables' => ['nullable', 'array'],
        ];
    }
}
