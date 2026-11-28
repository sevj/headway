<?php

declare(strict_types=1);

namespace Headway\Schedule;

/**
 * A schedule whose entries change while the scheduler worker runs.
 *
 * @internal
 */
interface RefreshableScheduleInterface
{
    public function version(): string;
}
