<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreChatRequest extends FormRequest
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
            'title' => ['nullable', 'string', 'max:255'],
            // Optional — the model is chosen (and switchable) inside the chat.
            'model_id' => ['nullable', 'uuid', 'exists:models,id'],
            'project_id' => ['nullable', 'uuid', 'exists:projects,id'],
        ];
    }
}
