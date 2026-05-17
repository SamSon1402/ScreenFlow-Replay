<?php

declare(strict_types=1);

namespace App\Enums;

enum RecordingStatus: string
{
    case Uploaded   = 'uploaded';
    case Queued     = 'queued';
    case Parsing    = 'parsing';
    case Ready      = 'ready';
    case Failed     = 'failed';

    /**
     * Whether the recording can transition into the given target state.
     * Centralising this here keeps the state machine in one place and out
     * of every controller and job that touches Recording.
     */
    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Uploaded => in_array($target, [self::Queued, self::Failed], true),
            self::Queued   => in_array($target, [self::Parsing, self::Failed], true),
            self::Parsing  => in_array($target, [self::Ready, self::Failed], true),
            self::Ready, self::Failed => false,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Ready || $this === self::Failed;
    }
}
