<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Job\JobDescriber;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Takes over a Symfony schedule: same triggers, but each due occurrence becomes a RunJob sent to the job transport.
 *
 * @internal
 */
final class HostScheduleDecorator implements ScheduleProviderInterface
{
    private ?Schedule $schedule = null;

    public function __construct(
        private readonly ScheduleProviderInterface $inner,
        private readonly string $name,
        private readonly Planner $planner,
        private readonly JobDescriber $describer,
        private readonly CacheInterface $state,
        private readonly ?LockFactory $locks = null,
    ) {
    }

    public function getSchedule(): Schedule
    {
        if (null !== $this->schedule) {
            return $this->schedule;
        }

        $host = $this->inner->getSchedule();
        $schedule = new Schedule();
        foreach ($host->getRecurringMessages() as $message) {
            $job = $this->describer->describe($this->name, $message);
            $schedule->add(RecurringMessage::trigger($message->getTrigger(), new PlannedRunProvider($job, $this->planner)));
        }

        $lock = $host->getLock() ?? $this->locks?->createLock('headway.schedule.'.$this->name);
        if (null !== $lock) {
            $schedule->lock($lock);
        }
        $schedule->stateful($host->getState() ?? $this->state);

        return $this->schedule = $schedule;
    }
}
