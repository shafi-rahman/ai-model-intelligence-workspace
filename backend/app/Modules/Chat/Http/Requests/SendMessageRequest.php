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
            // A message OR at least one attachment must be present.
            'message' => ['nullable', 'string', 'max:50000', 'required_without:attachments'],
            'attachments' => ['nullable', 'array', 'max:6'],
            'attachments.*.name' => ['required', 'string', 'max:255'],
            'attachments.*.kind' => ['required', 'in:text,image'],
            'attachments.*.mime' => ['nullable', 'string', 'max:120'],
            // ~200k chars of extracted text per file; data-URL images up to ~6MB.
            'attachments.*.text' => ['nullable', 'string', 'max:200000'],
            'attachments.*.url' => ['nullable', 'string', 'max:8000000'],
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
        return collect($this->input('attachments', []) ?? [])
            ->map(fn (array $a): array => [
                'name' => (string) ($a['name'] ?? 'file'),
                'kind' => ($a['kind'] ?? 'text') === 'image' ? 'image' : 'text',
                'mime' => $a['mime'] ?? null,
                'text' => ($a['kind'] ?? null) === 'image' ? null : ($a['text'] ?? null),
                'url' => ($a['kind'] ?? null) === 'image' ? ($a['url'] ?? null) : null,
            ])
            ->all();
    }
}
