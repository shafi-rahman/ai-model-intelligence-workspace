<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Resources;

use App\Modules\Comparison\Models\JudgeResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JudgeResult */
class JudgeResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'judge_model_id' => $this->judge_model_id,
            'rubric_version' => $this->rubric_version,
            'accuracy' => $this->accuracy,
            'completeness' => $this->completeness,
            'structure' => $this->structure,
            'creativity' => $this->creativity,
            'reasoning' => $this->reasoning,
            'overall' => $this->overall,
            'rationale' => $this->rationale,
            'self_judged' => $this->self_judged,
        ];
    }
}
