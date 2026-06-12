<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Actions;

use App\Models\User;
use App\Modules\PromptLibrary\Models\PromptTemplate;
use App\Modules\PromptLibrary\Models\PromptTemplateVersion;
use Illuminate\Support\Facades\DB;

/**
 * Appends a new immutable version (next number) and makes it current.
 */
final class AddPromptVersion
{
    /**
     * @param  array{body: string, variables?: array<string,mixed>|null}  $data
     */
    public function execute(User $user, PromptTemplate $template, array $data): PromptTemplateVersion
    {
        return DB::transaction(function () use ($user, $template, $data): PromptTemplateVersion {
            $next = ((int) $template->versions()->max('version')) + 1;

            $version = $template->versions()->create([
                'version' => $next,
                'body' => $data['body'],
                'variables' => $data['variables'] ?? null,
                'created_by' => $user->id,
            ]);

            $template->update(['current_version_id' => $version->id]);

            return $version;
        });
    }
}
