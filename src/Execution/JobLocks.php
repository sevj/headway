<?php

declare(strict_types=1);

namespace Headway\Execution;

use Psr\Clock\ClockInterface;

/**
 * Keeps one execution of a job at a time. The lock names the execution and the worker that hold it, so a lock
 * left by a worker that stopped mid-job is taken back as soon as that is known: the execution it protected is
 * over or gone, its worker was replaced by a newer one (a restarted container), or it is past its time.
 *
 * @internal
 */
final readonly class JobLocks
{
    private const int NO_SUCH_PROCESS = 3;

    public function __construct(
        private JobLockStoreInterface $locks,
        private ExecutionStoreInterface $executions,
        private ClockInterface $clock,
    ) {
    }

    public function acquire(string $jobId, string $executionId, int $ttl): bool
    {
        $expiresAt = $this->clock->now()->modify(\sprintf('+%d seconds', $ttl));
        if ($this->locks->tryLock($jobId, $executionId, WorkerName::instance(), $expiresAt)) {
            return true;
        }

        $held = $this->locks->lockOf($jobId);
        if (null !== $held && !$this->free($held)) {
            return false;
        }

        return $this->locks->tryLock($jobId, $executionId, WorkerName::instance(), $expiresAt);
    }

    public function release(string $jobId, string $executionId): void
    {
        $this->locks->unlock($jobId, $executionId);
    }

    public function held(string $jobId): ?JobLock
    {
        return $this->locks->lockOf($jobId);
    }

    public function releaseByOperator(string $jobId, string $operator): bool
    {
        $held = $this->locks->lockOf($jobId);

        return null !== $held && $this->take($held, Note::make(Note::LOCK_RELEASED, $operator));
    }

    /**
     * @return int how many stale locks were taken back
     */
    public function sweep(): int
    {
        $freed = 0;
        foreach ($this->locks->locks() as $lock) {
            if ($this->free($lock)) {
                ++$freed;
            }
        }

        return $freed;
    }

    private function free(JobLock $lock): bool
    {
        $note = $this->staleness($lock);

        return null !== $note && $this->take($lock, $note);
    }

    private function staleness(JobLock $lock): ?string
    {
        $execution = $this->executions->get($lock->executionId);
        if (null === $execution || !\in_array($execution->status, [ExecutionStatus::Scheduled, ExecutionStatus::Running, ExecutionStatus::TooLong], true)) {
            return '';
        }
        if ($this->locks->workerReplaced($lock->worker) || $this->deadHere($lock->worker)) {
            return Note::make(Note::WORKER_LOST, self::process($lock->worker));
        }
        if ($lock->expiresAt < $this->clock->now()) {
            return Note::LOCK_EXPIRED;
        }

        return null;
    }

    private function take(JobLock $lock, string $note): bool
    {
        if (!$this->locks->unlock($lock->jobId, $lock->executionId)) {
            return false;
        }
        $execution = $this->executions->get($lock->executionId);
        if ('' !== $note && null !== $execution && \in_array($execution->status, [ExecutionStatus::Running, ExecutionStatus::TooLong], true)) {
            $this->executions->finish($lock->executionId, new Outcome(false, note: $note));
        }

        return true;
    }

    /**
     * A worker of this very host whose process is gone, when the host can tell.
     */
    private function deadHere(string $instance): bool
    {
        [$host, $pid] = explode(':', $instance) + ['', ''];
        if ($host !== WorkerName::host() || !ctype_digit($pid) || !\function_exists('posix_kill')) {
            return false;
        }

        return !posix_kill((int) $pid, 0) && self::NO_SUCH_PROCESS === posix_get_last_error();
    }

    private static function process(string $instance): string
    {
        $parts = explode(':', $instance);

        return implode(':', \array_slice($parts, 0, 2));
    }
}
