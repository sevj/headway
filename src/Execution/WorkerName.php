<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * @internal
 */
final class WorkerName
{
    private static ?string $instance = null;

    public static function current(): string
    {
        return self::host().':'.getmypid();
    }

    public static function instance(): string
    {
        return self::$instance ??= self::current().':'.bin2hex(random_bytes(4));
    }

    public static function host(): string
    {
        return gethostname() ?: 'unknown';
    }
}
