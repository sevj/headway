<?php

declare(strict_types=1);

namespace Headway\Health;

use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Job\JobCatalog;
use Psr\Clock\ClockInterface;

/**
 * @internal
 */
final readonly class HealthChecks
{
    public function __construct(
        private JobCatalog $catalog,
        private ExecutionStoreInterface $executions,
        private JobStateStoreInterface $states,
        private ClockInterface $clock,
        private int $grace = 120,
        private int $heartbeatTimeout = 90,
        private int $pausedDays = 7,
    ) {
    }

    /**
     * @return list<HealthCheck>
     */
    public function all(): array
    {
        return [
            $this->worker(),
            $this->queue(),
            $this->recent(ExecutionStatus::Failed, 'failed', 'failed runs'),
            $this->recent(ExecutionStatus::Missed, 'missed', 'missed runs'),
            $this->paused(),
        ];
    }

    private function worker(): HealthCheck
    {
        $now = $this->clock->now();
        $beats = $this->states->heartbeats();
        $silent = [];
        $alive = [];
        foreach ($this->catalog->names() as $schedule) {
            $beat = $beats[$schedule] ?? null;
            if (null === $beat || $beat['at'] < $now->modify(\sprintf('-%d seconds', $this->heartbeatTimeout))) {
                $silent[] = $schedule;
            } else {
                $alive[] = \sprintf('%s (%s, %d s ago)', $schedule, $beat['worker'], $now->getTimestamp() - $beat['at']->getTimestamp());
            }
        }

        if ([] !== $silent) {
            return new HealthCheck('scheduler_worker', 'Scheduler worker', HealthCheck::CRITICAL, \sprintf(
                'No scheduler worker reads %s: every job of %s is missed. Run "messenger:consume %s".',
                implode(', ', $silent),
                1 === \count($silent) ? 'it' : 'them',
                implode(' ', array_map(static fn (string $name): string => 'scheduler_'.$name, $this->catalog->names())),
            ));
        }

        return new HealthCheck('scheduler_worker', 'Scheduler worker', HealthCheck::OK, 'Ticking: '.implode(', ', $alive));
    }

    private function queue(): HealthCheck
    {
        $stuck = $this->executions->queuedBefore($this->clock->now()->modify(\sprintf('-%d seconds', $this->grace)));
        if ([] === $stuck) {
            return new HealthCheck('job_transport', 'Job transport', HealthCheck::OK, 'Every run sent to the job transport was picked up.');
        }

        return new HealthCheck('job_transport', 'Job transport', HealthCheck::CRITICAL, \sprintf(
            '%d run%s waited more than %d s for a worker, the oldest for %s. Is a worker consuming the job transport?',
            \count($stuck),
            1 === \count($stuck) ? '' : 's',
            $this->grace,
            $stuck[0]->jobId,
        ));
    }

    private function recent(ExecutionStatus $status, string $id, string $label): HealthCheck
    {
        $count = $this->executions->countByStatus($this->clock->now()->modify('-24 hours'))[$status->value] ?? 0;

        return 0 === $count
            ? new HealthCheck($id, ucfirst($label), HealthCheck::OK, \sprintf('No %s in the last 24 h.', $label))
            : new HealthCheck($id, ucfirst($label), HealthCheck::WARNING, \sprintf('%d %s in the last 24 h.', $count, 1 === $count ? rtrim($label, 's') : $label));
    }

    private function paused(): HealthCheck
    {
        $limit = $this->clock->now()->modify(\sprintf('-%d days', $this->pausedDays));
        $long = array_keys(array_filter($this->states->paused(), static fn (array $state): bool => $state['paused_at'] < $limit));

        return [] === $long
            ? new HealthCheck('paused', 'Paused jobs', HealthCheck::OK, \sprintf('No job paused for more than %d days.', $this->pausedDays))
            : new HealthCheck('paused', 'Paused jobs', HealthCheck::INFO, \sprintf('Paused for more than %d days: %s.', $this->pausedDays, implode(', ', $long)));
    }
}
