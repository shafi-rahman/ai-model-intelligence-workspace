<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromptTemplateVersion extends Model
{
    use HasUuids;

    protected $fillable = ['prompt_template_id', 'version', 'body', 'variables', 'created_by'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'variables' => 'array',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(PromptTemplate::class, 'prompt_template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
