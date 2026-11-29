<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Job\JobDescriber;
use Headway\Job\PolicyResolver;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Scheduler\Trigger\JitterTrigger;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Takes over a Symfony schedule: same triggers, but each due occurrence becomes a RunJob sent to the job transport.
 *
 * @internal
 */
final class HostScheduleDecorator implements ScheduleProviderInterface
{
    public const float LOCK_TTL = 30.0;

    private ?Schedule $schedule = null;
    private ?string $version = null;

    public function __construct(
        private readonly ScheduleProviderInterface $inner,
        private readonly string $name,
        private readonly Planner $planner,
        private readonly JobDescriber $describer,
        private readonly CacheInterface $state,
        private readonly ?LockFactory $locks = null,
        private readonly PolicyResolver $policies = new PolicyResolver(),
        private readonly string $environment = 'prod',
    ) {
    }

    public function getSchedule(): Schedule
    {
        if (null !== $this->schedule) {
            return $this->schedule;
        }

        $this->version = $this->inner instanceof RefreshableScheduleInterface ? $this->inner->version() : null;
        $host = $this->inner->getSchedule();
        $schedule = new Schedule();
        $this->fill($schedule, $host);

        $lock = $host->getLock() ?? $this->locks?->createLock('headway.schedule.'.$this->name, self::LOCK_TTL);
        if (null !== $lock) {
            $schedule->lock($lock);
        }
        $schedule->stateful($host->getState() ?? $this->state);

        return $this->schedule = $schedule;
    }

    /**
     * Reloads the entries of a schedule that changed since it was built; Symfony then rebuilds its heap.
     */
    public function refresh(): void
    {
        if (null === $this->schedule || !$this->inner instanceof RefreshableScheduleInterface || $this->inner->version() === $this->version) {
            return;
        }

        $this->version = $this->inner->version();
        $this->schedule->clear();
        $this->fill($this->schedule, $this->inner->getSchedule());
    }

    private function fill(Schedule $schedule, Schedule $host): void
    {
        $messages = [];
        foreach ($host->getRecurringMessages() as $message) {
            $job = $this->describer->describe($this->name, $message);
            $policies = $this->policies->for($job->id);
            if (!$policies->runsIn($this->environment)) {
                continue;
            }
            $trigger = $policies->jitter > 0 ? new JitterTrigger($message->getTrigger(), $policies->jitter) : $message->getTrigger();
            $messages[] = RecurringMessage::trigger($trigger, new PlannedRunProvider($job, $this->planner));
        }
        if ([] !== $messages) {
            $schedule->add(...$messages);
        }
    }
}
