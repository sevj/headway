<?php

declare(strict_types=1);

namespace Headway\Execution;

enum ExecutionStatus: string
{
    case Scheduled = 'scheduled';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case SkippedOverlap = 'skipped_overlap';
    case Missed = 'missed';
    case TooLong = 'too_long';
    case Cancelled = 'cancelled';

    public function isFinished(): bool
    {
        return !\in_array($this, [self::Scheduled, self::Running, self::TooLong], true);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Succeeded => 'ok',
            self::Failed => 'bad',
            self::Running => 'running',
            self::Scheduled => 'neutral',
            self::Missed, self::TooLong => 'warning',
            self::SkippedOverlap => 'info',
            self::Cancelled => 'off',
        };
    }
}
