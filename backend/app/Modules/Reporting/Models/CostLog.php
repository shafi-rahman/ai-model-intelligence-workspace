<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Models;

use App\Modules\Organization\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Computed cost for a usage_log. `unit_prices` captures point-in-time pricing so
 * historical cost stays correct when the pricing table changes (Spec 01).
 */
class CostLog extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $fillable = ['usage_log_id', 'organization_id', 'unit_prices', 'cost'];

    protected function casts(): array
    {
        return [
            'unit_prices' => 'array',
            'cost' => 'decimal:6',
        ];
    }

    public function usageLog(): BelongsTo
    {
        return $this->belongsTo(UsageLog::class);
    }
}
