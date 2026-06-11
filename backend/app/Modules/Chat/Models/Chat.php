<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use App\Models\User;
use App\Modules\Organization\Concerns\BelongsToOrganization;
use App\Modules\Project\Models\Project;
use App\Modules\Provider\Models\AiModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Chat extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'project_id', 'created_by', 'model_id', 'title'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
