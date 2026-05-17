<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Step;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Step
 */
final class StepResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'ordinal'    => $this->ordinal,
            'action'     => $this->action->value,
            'icon'       => $this->action->icon(),
            'label'      => $this->label,
            'selector'   => $this->selector,
            'value'      => $this->value,
            'frame_ms'   => $this->frame_ms,
            'confidence' => [
                'overall' => $this->conf_overall,
                'element' => $this->conf_element,
                'action'  => $this->conf_action,
                'value'   => $this->conf_value,
                'safety'  => $this->conf_safety,
            ],
            'needs_review'     => $this->needs_review,
            'ambiguity_reason' => $this->ambiguity_reason,
            'resolved_by_tier' => $this->resolved_by_tier?->value,
        ];
    }
}
