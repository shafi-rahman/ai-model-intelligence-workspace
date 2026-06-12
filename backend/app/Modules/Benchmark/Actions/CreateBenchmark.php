<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Actions;

use App\Models\User;
use App\Modules\Benchmark\Models\Benchmark;

final class CreateBenchmark
{
    /**
     * @param  array{name: string, prompts: array<int,string>, model_ids: array<int,string>}  $data
     */
    public function execute(User $user, array $data): Benchmark
    {
        return Benchmark::create([
            'created_by' => $user->id,
            'name' => $data['name'],
            'config' => [
                'prompts' => array_values($data['prompts']),
                'model_ids' => array_values($data['model_ids']),
            ],
        ]);
    }
}
