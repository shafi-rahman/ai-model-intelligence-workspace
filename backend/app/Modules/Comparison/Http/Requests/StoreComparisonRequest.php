<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Requests;

use App\Support\MessageAttachments;
use Illuminate\Foundation\Http\FormRequest;

class StoreComparisonRequest extends FormRequest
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
            'project_id' => ['nullable', 'uuid', 'exists:projects,id'],
            'prompt' => ['required', 'string', 'max:50000'],
            // 2–5 models per comparison (Spec 02 §7 decision).
            'model_ids' => ['required', 'array', 'min:2', 'max:5'],
            'model_ids.*' => ['uuid', 'distinct', 'exists:models,id'],
            ...MessageAttachments::rules(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function attachments(): array
    {
        return MessageAttachments::normalize($this->input('attachments'));
    }
}
