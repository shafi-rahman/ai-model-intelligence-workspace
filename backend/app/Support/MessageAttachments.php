<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shared handling of message reference-file attachments (chat + comparison):
 * validation rules, normalization for storage, lightweight display metadata, and
 * expansion into provider message parts — text files become extra text parts,
 * images become vision parts.
 */
final class MessageAttachments
{
    /**
     * Validation rules for an attachments array under the given key.
     *
     * @return array<string, mixed>
     */
    public static function rules(string $key = 'attachments'): array
    {
        return [
            $key => ['nullable', 'array', 'max:6'],
            "{$key}.*.name" => ['required', 'string', 'max:255'],
            "{$key}.*.kind" => ['required', 'in:text,image'],
            "{$key}.*.mime" => ['nullable', 'string', 'max:120'],
            // ~200k chars of extracted text per file; data-URL images up to ~6MB.
            "{$key}.*.text" => ['nullable', 'string', 'max:200000'],
            "{$key}.*.url" => ['nullable', 'string', 'max:8000000'],
        ];
    }

    /**
     * Normalize raw request input into the stored shape.
     *
     * @param  array<int, array<string, mixed>>|null  $raw
     * @return array<int, array<string, mixed>>
     */
    public static function normalize(?array $raw): array
    {
        return collect($raw ?? [])
            ->map(fn (array $a): array => [
                'name' => (string) ($a['name'] ?? 'file'),
                'kind' => ($a['kind'] ?? 'text') === 'image' ? 'image' : 'text',
                'mime' => $a['mime'] ?? null,
                'text' => ($a['kind'] ?? null) === 'image' ? null : ($a['text'] ?? null),
                'url' => ($a['kind'] ?? null) === 'image' ? ($a['url'] ?? null) : null,
            ])
            ->all();
    }

    /**
     * Lightweight metadata for API responses (no file bodies leave the server).
     *
     * @param  array<int, array<string, mixed>>|null  $attachments
     * @return array<int, array<string, mixed>>|null
     */
    public static function meta(?array $attachments): ?array
    {
        return collect($attachments ?? [])
            ->map(fn (array $a): array => [
                'name' => $a['name'] ?? 'file',
                'kind' => $a['kind'] ?? 'text',
                'mime' => $a['mime'] ?? null,
            ])
            ->all() ?: null;
    }

    /**
     * Append attachments to existing provider message parts.
     *
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<int, array<string, mixed>>|null  $attachments
     * @return array<int, array<string, mixed>>
     */
    public static function expand(array $parts, ?array $attachments): array
    {
        foreach ($attachments ?? [] as $att) {
            if (($att['kind'] ?? 'text') === 'image' && ! empty($att['url'])) {
                $parts[] = ['type' => 'image', 'url' => $att['url']];
            } elseif (! empty($att['text'])) {
                $name = $att['name'] ?? 'file';
                $parts[] = ['type' => 'text', 'text' => "[Reference file: {$name}]\n".$att['text']];
            }
        }

        return $parts;
    }
}
