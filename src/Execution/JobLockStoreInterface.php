<?php

declare(strict_types=1);

namespace Headway\Execution;

interface JobLockStoreInterface
{
    public function tryLock(string $jobId, string $executionId, string $worker, \DateTimeImmutable $expiresAt): bool;

    public function lockOf(string $jobId): ?JobLock;

    /**
     * @return list<JobLock>
     */
    public function locks(): array;

    public function unlock(string $jobId, string $executionId): bool;

    public function registerWorker(string $instance, string $host, int $pid): void;

    public function workerReplaced(string $instance): bool;
}
