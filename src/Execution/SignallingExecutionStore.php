<?php

declare(strict_types=1);

namespace Headway\Execution;

use Headway\Job\JobCatalog;
use Psr\EventDispatcher\EventDispatcherInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\SignalEvent;

/**
 * The execution store, telling the suite when a run failed, did not start or runs too long: a SignalEvent on the
 * event dispatcher, whoever recorded it (the job handler, the detector or the planner). Flagman turns them into
 * alerts. Decorates the store only with switchyard-contracts.
 *
 * @internal
 */
final readonly class SignallingExecutionStore implements ExecutionStoreInterface, ExecutionBatchInterface
{
    public const string FAILED = 'headway.job.failed';
    public const string MISSED = 'headway.job.missed';
    public const string TOO_LONG = 'headway.job.too_long';

    public function __construct(
        private ExecutionStoreInterface $inner,
        private EventDispatcherInterface $events,
        private JobCatalog $catalog,
    ) {
    }

    public function finish(string $executionId, Outcome $outcome): void
    {
        $this->inner->finish($executionId, $outcome);
        if (!$outcome->succeeded && null !== $execution = $this->inner->get($executionId)) {
            $error = trim(strtok((string) ($outcome->errorMessage ?? $outcome->note ?? ''), "\n") ?: '');
            $this->signal(self::FAILED, $execution->jobId, \sprintf('Run of %s failed%s', $this->label($execution->jobId), '' === $error ? '' : ': '.mb_substr($error, 0, 200)), $executionId);
        }
    }

    public function recordMissed(string $jobId, string $schedule, \DateTimeImmutable $scheduledAt, ?\DateTimeImmutable $previousOccurrence, string $note): void
    {
        $this->inner->recordMissed($jobId, $schedule, $scheduledAt, $previousOccurrence, $note);
        $this->signal(self::MISSED, $jobId, \sprintf('Run of %s planned at %s did not start', $this->label($jobId), $scheduledAt->format('Y-m-d H:i')), null);
    }

    public function markMissed(string $executionId, string $note): void
    {
        $this->inner->markMissed($executionId, $note);
        if (null !== $execution = $this->inner->get($executionId)) {
            $this->signal(self::MISSED, $execution->jobId, \sprintf('Run of %s planned at %s was not picked up', $this->label($execution->jobId), $execution->scheduledAt->format('Y-m-d H:i')), $executionId);
        }
    }

    public function markOverran(string $executionId): void
    {
        $this->inner->markOverran($executionId);
        if (null !== $execution = $this->inner->get($executionId)) {
            $this->signal(self::TOO_LONG, $execution->jobId, \sprintf('Run of %s started at %s runs longer than allowed', $this->label($execution->jobId), ($execution->startedAt ?? $execution->scheduledAt)->format('Y-m-d H:i')), $executionId);
        }
    }

    public function enqueue(string $jobId, string $schedule, Trigger $trigger, \DateTimeImmutable $scheduledAt, ?string $operator = null, array $parameters = []): string
    {
        return $this->inner->enqueue($jobId, $schedule, $trigger, $scheduledAt, $operator, $parameters);
    }

    public function start(string $executionId, string $worker): bool
    {
        return $this->inner->start($executionId, $worker);
    }

    public function skipOverlap(string $executionId, string $note): void
    {
        $this->inner->skipOverlap($executionId, $note);
    }

    public function cancel(string $executionId, string $note): void
    {
        $this->inner->cancel($executionId, $note);
    }

    public function cancelByOperator(string $executionId, string $operator): bool
    {
        return $this->inner->cancelByOperator($executionId, $operator);
    }

    public function attachStarted(string $executionId, string $reference): void
    {
        $this->inner->attachStarted($executionId, $reference);
    }

    public function followingStarted(): array
    {
        return $this->inner->followingStarted();
    }

    public function get(string $executionId): ?Execution
    {
        return $this->inner->get($executionId);
    }

    public function getEach(array $executionIds): array
    {
        if ($this->inner instanceof ExecutionBatchInterface) {
            return $this->inner->getEach($executionIds);
        }
        $executions = [];
        foreach ($executionIds as $id) {
            if (null !== $execution = $this->inner->get($id)) {
                $executions[$id] = $execution;
            }
        }

        return $executions;
    }

    public function endedByJob(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ($this->inner instanceof ExecutionBatchInterface) {
            return $this->inner->endedByJob($from, $to);
        }

        return EndedByJob::count($this->inner->between($from, $to));
    }

    public function countByHour(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ($this->inner instanceof ExecutionBatchInterface) {
            return $this->inner->countByHour($from, $to);
        }

        return ByHour::count($this->inner->between($from, $to));
    }

    public function drawnBetween(\DateTimeImmutable $from, \DateTimeImmutable $to, array $quietJobs): array
    {
        if ($this->inner instanceof ExecutionBatchInterface) {
            return $this->inner->drawnBetween($from, $to, $quietJobs);
        }

        return DrawnBetween::filter($this->inner->between($from, $to), $quietJobs);
    }

    public function recentOfEach(array $jobIds, int $limit): array
    {
        if ($this->inner instanceof ExecutionBatchInterface) {
            return $this->inner->recentOfEach($jobIds, $limit);
        }
        $recent = [];
        foreach ($jobIds as $jobId) {
            $recent[$jobId] = $this->inner->recent($jobId, $limit);
        }

        return $recent;
    }

    public function lastOf(string $jobId): ?Execution
    {
        return $this->inner->lastOf($jobId);
    }

    public function recent(?string $jobId = null, int $limit = 50): array
    {
        return $this->inner->recent($jobId, $limit);
    }

    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->inner->between($from, $to);
    }

    public function search(\DateTimeImmutable $since, ?ExecutionStatus $status = null, ?string $jobId = null, array $quietJobs = [], int $limit = 50, int $offset = 0): array
    {
        return $this->inner->search($since, $status, $jobId, $quietJobs, $limit, $offset);
    }

    public function count(\DateTimeImmutable $since, ?ExecutionStatus $status = null, ?string $jobId = null, array $quietJobs = []): int
    {
        return $this->inner->count($since, $status, $jobId, $quietJobs);
    }

    public function queuedBefore(\DateTimeImmutable $before): array
    {
        return $this->inner->queuedBefore($before);
    }

    public function running(): array
    {
        return $this->inner->running();
    }

    public function countByStatus(\DateTimeImmutable $since): array
    {
        return $this->inner->countByStatus($since);
    }

    public function workerHosts(\DateTimeImmutable $since): array
    {
        return $this->inner->workerHosts($since);
    }

    public function prune(\DateTimeImmutable $before, \DateTimeImmutable $failuresBefore): int
    {
        return $this->inner->prune($before, $failuresBefore);
    }

    private function label(string $jobId): string
    {
        return $this->catalog->find($jobId)->label ?? $jobId;
    }

    private function signal(string $type, string $jobId, string $message, ?string $executionId): void
    {
        $this->events->dispatch(new SignalEvent($type, new ObjectReference('headway', 'job', $jobId), $message, ['job' => $jobId] + (null === $executionId ? [] : ['execution' => $executionId])));
    }
}
