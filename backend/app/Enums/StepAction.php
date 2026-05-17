<?php

declare(strict_types=1);

namespace App\Enums;

enum StepAction: string
{
    case Navigate = 'navigate';
    case Click    = 'click';
    case Type     = 'type';
    case Select   = 'select';
    case Upload   = 'upload';
    case Scroll   = 'scroll';
    case Wait     = 'wait';
    case Submit   = 'submit';
    case Assert   = 'assert';

    /**
     * Actions that mutate state on the target site. Used by the safety
     * scorer — if confidence is low on a state-changing action, we flag
     * it harder than a click on a tab.
     */
    public function isStateChanging(): bool
    {
        return match ($this) {
            self::Click, self::Type, self::Select, self::Upload, self::Submit => true,
            self::Navigate, self::Scroll, self::Wait, self::Assert => false,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Navigate => '🌐',
            self::Click    => '🖱️',
            self::Type     => '⌨️',
            self::Select   => '▾',
            self::Upload   => '📤',
            self::Scroll   => '📜',
            self::Wait     => '⏳',
            self::Submit   => '✓',
            self::Assert   => '🎯',
        };
    }
}
