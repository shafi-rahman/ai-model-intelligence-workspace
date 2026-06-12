<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Support\ModelPricing;
use Illuminate\Database\Seeder;

/**
 * Backfills prices onto already-synced models from the maintained reference.
 * Idempotent; only touches models that have a matching price and aren't priced yet.
 */
class ModelPricingSeeder extends Seeder
{
    public function run(): void
    {
        AiModel::query()
            ->whereNull('input_price')
            ->chunkById(200, function ($models) {
                foreach ($models as $model) {
                    $price = ModelPricing::for($model->model_key);
                    if ($price !== null) {
                        $model->update(['input_price' => $price['input'], 'output_price' => $price['output']]);
                    }
                }
            });
    }
}
