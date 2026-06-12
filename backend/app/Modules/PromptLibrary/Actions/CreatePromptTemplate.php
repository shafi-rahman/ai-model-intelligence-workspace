<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Actions;

use App\Models\User;
use App\Modules\PromptLibrary\Models\PromptTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Creates a template plus its first version, and points current_version_id at it.
 */
final class CreatePromptTemplate
{
    /**
     * @param  array{name: string, body: string, category?: string|null, visibility?: string|null, variables?: array<string,mixed>|null}  $data
     */
    public function execute(User $user, array $data): PromptTemplate
    {
        return DB::transaction(function () use ($user, $data): PromptTemplate {
            $template = PromptTemplate::create([
                'created_by' => $user->id,
                'name' => $data['name'],
                'category' => $data['category'] ?? null,
                'visibility' => $data['visibility'] ?? 'private',
            ]);

            $version = $template->versions()->create([
                'version' => 1,
                'body' => $data['body'],
                'variables' => $data['variables'] ?? null,
                'created_by' => $user->id,
            ]);

            $template->update(['current_version_id' => $version->id]);

            return $template->load('currentVersion');
        });
    }
}
