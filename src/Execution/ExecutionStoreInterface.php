<?php

declare(strict_types=1);

namespace Headway\Execution;

interface ExecutionStoreInterface
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function enqueue(string $jobId, string $schedule, Trigger $trigger, \DateTimeImmutable $scheduledAt, ?string $operator = null, array $parameters = []): string;

    /**
     * Turns a queued execution into a running one. Returns false when it is no longer queued.
     */
    public function start(string $executionId, string $worker): bool;

    public function finish(string $executionId, Outcome $outcome): void;

    public function skipOverlap(string $executionId, string $note): void;

    public function cancel(string $executionId, string $note): void;

    /**
     * Cancels an execution an operator asked to stop, if it still can be (see Execution::isCancellable()).
     */
    public function cancelByOperator(string $executionId, string $operator): bool;

    /**
     * Records what a run started in another product; the run stays running until that work ends.
     */
    public function attachStarted(string $executionId, string $reference): void;

    /**
     * Running executions that wait for the work they started in another product.
     *
     * @return list<Execution>
     */
    public function followingStarted(): array;

    /**
     * Records missed occurrences. Consecutive misses of a job are grouped into one execution.
     */
    public function recordMissed(string $jobId, string $schedule, \DateTimeImmutable $scheduledAt, ?\DateTimeImmutable $previousOccurrence, string $note): void;

    public function get(string $executionId): ?Execution;

    public function lastOf(string $jobId): ?Execution;

    /**
     * @return list<Execution>
     */
    public function recent(?string $jobId = null, int $limit = 50): array;

    /**
     * Executions scheduled from $from (included) to $to (excluded), oldest first.
     *
     * @return list<Execution>
     */
    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /**
     * The newest executions scheduled since $since, optionally of one status or one job, leaving out the
     * successful runs of the jobs listed in $quietJobs. $offset skips the newest ones (a later page).
     *
     * @param list<string> $quietJobs
     *
     * @return list<Execution>
     */
    public function search(\DateTimeImmutable $since, ?ExecutionStatus $status = null, ?string $jobId = null, array $quietJobs = [], int $limit = 50, int $offset = 0): array;

    /**
     * How many executions search() finds with the same criteria, without a limit.
     *
     * @param list<string> $quietJobs
     */
    public function count(\DateTimeImmutable $since, ?ExecutionStatus $status = null, ?string $jobId = null, array $quietJobs = []): int;

    /**
     * Queued executions that no worker started since $before.
     *
     * @return list<Execution>
     */
    public function queuedBefore(\DateTimeImmutable $before): array;

    /**
     * @return list<Execution>
     */
    public function running(): array;

    public function markMissed(string $executionId, string $note): void;

    public function markOverran(string $executionId): void;

    /**
     * @return array<string, int> count by status of the executions scheduled since $since
     */
    public function countByStatus(\DateTimeImmutable $since): array;

    /**
     * The servers the workers that started runs since $since ran on.
     *
     * @return list<string>
     */
    public function workerHosts(\DateTimeImmutable $since): array;

    public function prune(\DateTimeImmutable $before, \DateTimeImmutable $failuresBefore): int;
}
