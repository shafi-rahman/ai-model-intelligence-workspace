<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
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
            'message' => ['required', 'string', 'max:50000'],
        ];
    }

    /**
     * The multi-part content for the user message.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parts(): array
    {
        return [['type' => 'text', 'text' => (string) $this->string('message')]];
    }
}
