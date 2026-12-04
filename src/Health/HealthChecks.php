<?php

declare(strict_types=1);

namespace Headway\Health;

use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Job\JobCatalog;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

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
        private ?object $state = null,
        private ?LockFactory $locks = null,
    ) {
    }

    /**
     * @return list<HealthCheck>
     */
    public function all(): array
    {
        $counts = $this->executions->countByStatus($this->clock->now()->modify('-24 hours'));
        $hosts = \count($this->executions->workerHosts($this->clock->now()->modify('-1 hour')));

        return [
            $this->worker(),
            $this->queue(),
            $this->recent($counts, ExecutionStatus::Failed, 'failed', 'failed runs'),
            $this->recent($counts, ExecutionStatus::Missed, 'missed', 'missed runs'),
            $this->paused(),
            $this->state($hosts),
            $this->lock($hosts),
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
            $command = 'messenger:consume '.implode(' ', array_map(static fn (string $name): string => 'scheduler_'.$name, $this->catalog->names()));

            return new HealthCheck('scheduler_worker', 'Scheduler worker', HealthCheck::CRITICAL, \sprintf(
                'No scheduler worker reads %s: every job of %s is missed. Run "%s".',
                implode(', ', $silent),
                1 === \count($silent) ? 'it' : 'them',
                $command,
            ), 'health.detail.worker_silent', ['%schedules%' => implode(', ', $silent), '%count%' => \count($silent), '%command%' => $command]);
        }

        return new HealthCheck('scheduler_worker', 'Scheduler worker', HealthCheck::OK, 'Ticking: '.implode(', ', $alive), 'health.detail.worker_ticking', ['%schedules%' => implode(', ', $alive)]);
    }

    private function queue(): HealthCheck
    {
        $stuck = $this->executions->queuedBefore($this->clock->now()->modify(\sprintf('-%d seconds', $this->grace)));
        if ([] === $stuck) {
            return new HealthCheck('job_transport', 'Job transport', HealthCheck::OK, 'Every run sent to the job transport was picked up.', 'health.detail.transport_ok');
        }

        return new HealthCheck('job_transport', 'Job transport', HealthCheck::CRITICAL, \sprintf(
            '%d run%s waited more than %d s for a worker, the oldest for %s. Is a worker consuming the job transport?',
            \count($stuck),
            1 === \count($stuck) ? '' : 's',
            $this->grace,
            $stuck[0]->jobId,
        ), 'health.detail.transport_stuck', ['%count%' => \count($stuck), '%grace%' => $this->grace, '%job%' => $stuck[0]->jobId]);
    }

    /**
     * @param array<string, int> $counts the executions of the last 24 hours, by status
     */
    private function recent(array $counts, ExecutionStatus $status, string $id, string $label): HealthCheck
    {
        $count = $counts[$status->value] ?? 0;

        return 0 === $count
            ? new HealthCheck($id, ucfirst($label), HealthCheck::OK, \sprintf('No %s in the last 24 h.', $label), 'health.detail.'.$id, ['%count%' => 0])
            : new HealthCheck($id, ucfirst($label), HealthCheck::WARNING, \sprintf('%d %s in the last 24 h.', $count, 1 === $count ? rtrim($label, 's') : $label), 'health.detail.'.$id, ['%count%' => $count]);
    }

    /**
     * @param int $hosts how many workers ran on in the last hour
     */
    private function state(int $hosts): HealthCheck
    {
        $kind = StoreKind::ofCache($this->state);

        return match (true) {
            StoreKind::Memory === $kind => new HealthCheck('state', 'Schedule state', HealthCheck::CRITICAL, 'The schedule state is kept in memory: a restarted scheduler worker forgets where it stopped and never sees the runs it missed. Set headway.state_pool to a persistent cache pool.', 'health.detail.state_memory'),
            StoreKind::Local === $kind && $hosts > 1 => new HealthCheck('state', 'Schedule state', HealthCheck::WARNING, \sprintf('The schedule state is kept on one server, but workers ran on %d hosts in the last hour (a container counts as a host): a scheduler worker on another server does not know where the first one stopped. Use a shared pool (Redis, database).', $hosts), 'health.detail.state_local_many', ['%count%' => $hosts]),
            StoreKind::Local === $kind => new HealthCheck('state', 'Schedule state', HealthCheck::INFO, 'The schedule state is kept on this server: fine while one server runs the scheduler worker.', 'health.detail.state_local'),
            StoreKind::Shared === $kind => new HealthCheck('state', 'Schedule state', HealthCheck::OK, 'The schedule state is kept in a shared store.', 'health.detail.state_shared'),
            default => new HealthCheck('state', 'Schedule state', HealthCheck::INFO, 'Headway cannot tell whether the schedule state is shared between servers.', 'health.detail.state_unknown'),
        };
    }

    /**
     * @param int $hosts how many workers ran on in the last hour
     */
    private function lock(int $hosts): HealthCheck
    {
        if (null === $this->locks) {
            return new HealthCheck('lock', 'Lock', HealthCheck::WARNING, 'Locking is off (headway.lock_factory: null): two scheduler workers both send every run, and runs of a job may overlap.', 'health.detail.lock_off');
        }
        $kind = StoreKind::ofLocks($this->locks);

        return match (true) {
            StoreKind::Memory === $kind => new HealthCheck('lock', 'Lock', HealthCheck::WARNING, 'Locks are kept in each worker\'s memory: they keep neither two scheduler workers nor two runs of a job apart.', 'health.detail.lock_memory'),
            StoreKind::Local === $kind && $hosts > 1 => new HealthCheck('lock', 'Lock', HealthCheck::WARNING, \sprintf('Locks are local to one server, but workers ran on %d hosts in the last hour (a container counts as a host): they do not keep the servers apart. Use a shared lock store (Redis, database).', $hosts), 'health.detail.lock_local_many', ['%count%' => $hosts]),
            StoreKind::Local === $kind => new HealthCheck('lock', 'Lock', HealthCheck::INFO, 'Locks are local to this server: fine while one server runs the workers.', 'health.detail.lock_local'),
            default => new HealthCheck('lock', 'Lock', HealthCheck::OK, 'Locks are kept in a shared store.', 'health.detail.lock_shared'),
        };
    }

    private function paused(): HealthCheck
    {
        $limit = $this->clock->now()->modify(\sprintf('-%d days', $this->pausedDays));
        $long = array_keys(array_filter($this->states->paused(), static fn (array $state): bool => $state['paused_at'] < $limit));

        return [] === $long
            ? new HealthCheck('paused', 'Paused jobs', HealthCheck::OK, \sprintf('No job paused for more than %d days.', $this->pausedDays), 'health.detail.paused_none', ['%days%' => $this->pausedDays])
            : new HealthCheck('paused', 'Paused jobs', HealthCheck::INFO, \sprintf('Paused for more than %d days: %s.', $this->pausedDays, implode(', ', $long)), 'health.detail.paused_long', ['%days%' => $this->pausedDays, '%jobs%' => implode(', ', $long)]);
    }
}
