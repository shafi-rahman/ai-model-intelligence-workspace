<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddPromptVersionRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:100000'],
            'variables' => ['nullable', 'array'],
        ];
    }
}
