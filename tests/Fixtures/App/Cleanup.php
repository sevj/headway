<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures\App;

use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCronTask('0 6 * * *', method: 'purge', transports: 'cleanup')]
final class Cleanup
{
    public static int $purged = 0;

    public function purge(): string
    {
        ++self::$purged;

        return 'purged 3 carts';
    }
}
