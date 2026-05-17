<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string  $id
 * @property string  $workflow_id
 * @property int     $user_id
 * @property string  $instruction
 * @property string|null $interpreted_action
 * @property array<string,mixed>|null $patch
 * @property array<string>|null $affected_step_ids
 * @property string|null $llm_response
 * @property string  $status
 * @property string|null $rejection_reason
 */
final class Refinement extends Model
{
    use HasUlids;

    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPLIED  = 'applied';
    public const STATUS_REJECTED = 'rejected';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'patch'             => 'array',
            'affected_step_ids' => 'array',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
