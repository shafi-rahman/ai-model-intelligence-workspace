<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Requests;

use App\Support\MessageAttachments;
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
            // A message OR at least one attachment must be present.
            'message' => ['nullable', 'string', 'max:50000', 'required_without:attachments'],
            ...MessageAttachments::rules(),
        ];
    }

    /**
     * The multi-part content for the user message (the typed text only — files are
     * carried separately in {@see attachments()} so the chat bubble stays clean).
     *
     * @return array<int, array<string, mixed>>
     */
    public function parts(): array
    {
        $message = trim((string) $this->string('message'));

        return $message === '' ? [] : [['type' => 'text', 'text' => $message]];
    }

    /**
     * Normalized reference files attached to the message.
     *
     * @return array<int, array<string, mixed>>
     */
    public function attachments(): array
    {
        return MessageAttachments::normalize($this->input('attachments'));
    }
}
