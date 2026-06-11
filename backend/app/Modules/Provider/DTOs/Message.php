<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * Normalized chat message. Multi-part `parts` supports vision/file inputs and
 * matches messages.content jsonb in the data model (Spec 01 / Spec 02 §2).
 *
 * Each part is an associative array: ['type' => 'text'|'image'|'file', 'text' => ...,
 * 'url' => ..., 'mimeType' => ...].
 *
 * @param  array<int, array<string, mixed>>  $parts
 */
final readonly class Message
{
    public function __construct(
        public string $role,        // system|user|assistant|tool
        public array $parts,
        public ?string $toolCallId = null,
    ) {}

    public static function text(string $role, string $text): self
    {
        return new self($role, [['type' => 'text', 'text' => $text]]);
    }
}
