<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Headway's own maintenance tasks. Taken over like any host schedule, so they are recorded too.
 *
 * @internal
 */
final class HeadwaySchedule implements ScheduleProviderInterface
{
    private ?Schedule $schedule = null;

    public function getSchedule(): Schedule
    {
        return $this->schedule ??= (new Schedule())->add(
            RecurringMessage::cron('* * * * *', new RunCommandMessage('headway:detect')),
            RecurringMessage::cron('17 3 * * *', new RunCommandMessage('headway:prune')),
        );
    }
}
