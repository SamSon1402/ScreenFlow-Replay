<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RecordingStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string                $id
 * @property int                   $user_id
 * @property string                $original_filename
 * @property string                $storage_path
 * @property string                $mime_type
 * @property int                   $size_bytes
 * @property int|null              $duration_ms
 * @property RecordingStatus       $status
 * @property array<string,mixed>|null $metadata
 * @property \Carbon\Carbon|null   $parse_started_at
 * @property \Carbon\Carbon|null   $parse_completed_at
 * @property string|null           $failure_reason
 */
final class Recording extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status'             => RecordingStatus::class,
            'metadata'           => 'array',
            'parse_started_at'   => 'datetime',
            'parse_completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workflow(): HasOne
    {
        return $this->hasOne(Workflow::class);
    }

    /**
     * Transition this recording into a new status, refusing illegal moves.
     */
    public function transitionTo(RecordingStatus $target): void
    {
        if (! $this->status->canTransitionTo($target)) {
            throw new \DomainException(
                "Recording {$this->id} cannot move from {$this->status->value} to {$target->value}"
            );
        }
        $this->status = $target;
        $this->save();
    }
}
