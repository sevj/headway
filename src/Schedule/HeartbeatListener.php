<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\WorkerName;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Records that the scheduler worker is alive, for each schedule it reads, and reloads the jobs created
 * while it runs.
 *
 * @internal
 */
final class HeartbeatListener
{
    private ?\DateTimeImmutable $last = null;

    /**
     * @param list<string>                    $schedules
     * @param iterable<HostScheduleDecorator> $refreshable
     */
    public function __construct(
        private readonly JobStateStoreInterface $states,
        private readonly ClockInterface $clock,
        private readonly array $schedules,
        private readonly int $every = 10,
        private readonly iterable $refreshable = [],
    ) {
    }

    public function __invoke(WorkerRunningEvent $event): void
    {
        $now = $this->clock->now();
        if (null !== $this->last && $now < $this->last->modify(\sprintf('+%d seconds', $this->every))) {
            return;
        }

        $read = [];
        foreach ($event->getWorker()->getMetadata()->getTransportNames() as $transport) {
            $schedule = \is_string($transport) && str_starts_with($transport, 'scheduler_') ? substr($transport, 10) : null;
            if (null !== $schedule && \in_array($schedule, $this->schedules, true)) {
                $read[] = $schedule;
            }
        }
        if ([] === $read) {
            return;
        }

        $this->last = $now;
        $worker = WorkerName::current();
        foreach ($read as $schedule) {
            $this->states->beat($schedule, $worker);
        }
        foreach ($this->refreshable as $decorator) {
            $decorator->refresh();
        }
    }
}
