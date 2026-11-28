<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * @internal
 */
final class WorkerName
{
    public static function current(): string
    {
        return (gethostname() ?: 'unknown').':'.getmypid();
    }
}
