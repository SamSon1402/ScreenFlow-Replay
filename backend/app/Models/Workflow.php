<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string  $id
 * @property string  $recording_id
 * @property int     $user_id
 * @property string  $name
 * @property string|null $target_url
 * @property int     $overall_confidence
 * @property int     $ambiguous_count
 * @property int     $step_count
 * @property float   $parse_cost_usd
 * @property int     $parse_duration_ms
 * @property array<string,int>|null $model_usage
 * @property bool    $replay_safe
 */
final class Workflow extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'overall_confidence' => 'integer',
            'ambiguous_count'    => 'integer',
            'step_count'         => 'integer',
            'parse_cost_usd'     => 'float',
            'parse_duration_ms'  => 'integer',
            'model_usage'        => 'array',
            'replay_safe'        => 'boolean',
        ];
    }

    public function recording(): BelongsTo
    {
        return $this->belongsTo(Recording::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(Step::class)->orderBy('ordinal');
    }

    public function refinements(): HasMany
    {
        return $this->hasMany(Refinement::class)->latest();
    }

    /**
     * Recompute aggregate fields after steps change. Called from
     * ParserPipeline when a parse finishes and from RefinementService
     * when steps are added / removed / reordered.
     */
    public function recomputeAggregates(): void
    {
        $steps = $this->steps()->get(['conf_overall', 'needs_review']);

        $this->step_count         = $steps->count();
        $this->ambiguous_count    = $steps->where('needs_review', true)->count();
        $this->overall_confidence = $steps->isEmpty()
            ? 0
            : (int) round($steps->avg('conf_overall'));
        $this->replay_safe        = $this->ambiguous_count === 0
            && $this->overall_confidence >= (int) (config('ai.confidence.ambiguous_below') * 100);

        $this->save();
    }
}
