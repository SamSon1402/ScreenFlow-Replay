<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ModelTier;
use App\Enums\StepAction;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string  $id
 * @property string  $workflow_id
 * @property int     $ordinal
 * @property StepAction $action
 * @property string  $label
 * @property string|null $selector
 * @property array<string,int>|null $target_box
 * @property array<string,mixed>|null $value
 * @property int|null $frame_ms
 * @property int     $conf_element
 * @property int     $conf_action
 * @property int     $conf_value
 * @property int     $conf_safety
 * @property int     $conf_overall
 * @property bool    $needs_review
 * @property string|null $ambiguity_reason
 * @property array<string,mixed>|null $reasoning
 * @property ModelTier|null $resolved_by_tier
 */
final class Step extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'action'           => StepAction::class,
            'target_box'       => 'array',
            'value'            => 'array',
            'reasoning'        => 'array',
            'resolved_by_tier' => ModelTier::class,
            'needs_review'     => 'boolean',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }
}
