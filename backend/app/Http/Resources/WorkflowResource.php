<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Workflow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Workflow
 */
final class WorkflowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'target_url'     => $this->target_url,
            'recording_id'   => $this->recording_id,
            'confidence'     => [
                'overall'    => $this->overall_confidence,
                'ambiguous_count' => $this->ambiguous_count,
            ],
            'step_count'     => $this->step_count,
            'replay_safe'    => $this->replay_safe,
            'parse'          => [
                'cost_usd'    => $this->parse_cost_usd,
                'duration_ms' => $this->parse_duration_ms,
                'model_usage' => $this->model_usage ?? [],
            ],
            'steps'          => StepResource::collection($this->whenLoaded('steps')),
            'created_at'     => $this->created_at?->toIso8601String(),
            'updated_at'     => $this->updated_at?->toIso8601String(),
        ];
    }
}
