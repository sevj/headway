<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * What Headway notes on an execution, stored as a code with an optional value ("not_picked_up|120"), so the
 * screens show it in the reader's language.
 */
final class Note
{
    public const string WORKER_DOWN = 'worker_down';
    public const string NOT_PICKED_UP = 'not_picked_up';
    public const string STARTED_LATE = 'started_late';
    public const string OVERLAP = 'overlap';
    public const string PAUSED_WHILE_QUEUED = 'paused_while_queued';
    public const string TARGET_FAILED = 'target_failed';
    public const string TARGET_CANCELLED = 'target_cancelled';
    public const string TARGET_UNKNOWN = 'target_unknown';
    public const string CANCELLED_QUEUED = 'cancelled_queued';
    public const string CANCELLED_FOLLOWING = 'cancelled_following';
    public const string WORKER_LOST = 'worker_lost';
    public const string LOCK_EXPIRED = 'lock_expired';
    public const string LOCK_RELEASED = 'lock_released';

    public static function make(string $code, string|int|null $value = null): string
    {
        return null === $value ? $code : $code.'|'.$value;
    }
}
