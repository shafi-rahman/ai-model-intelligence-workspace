<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBenchmarkRequest extends FormRequest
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
            'prompts' => ['required', 'array', 'min:1', 'max:20'],
            'prompts.*' => ['required', 'string', 'max:50000'],
            'model_ids' => ['required', 'array', 'min:1', 'max:10'],
            'model_ids.*' => ['uuid', 'distinct', 'exists:models,id'],
        ];
    }
}
