<?php

declare(strict_types=1);

namespace Headway\Execution;

interface JobStateStoreInterface
{
    public function pause(string $jobId, string $by): void;

    public function resume(string $jobId): void;

    public function isPaused(string $jobId): bool;

    /**
     * @return array<string, array{paused_at: \DateTimeImmutable, paused_by: string}> keyed by job id
     */
    public function paused(): array;

    public function beat(string $schedule, string $worker): void;

    /**
     * @return array<string, array{at: \DateTimeImmutable, worker: string}> keyed by schedule
     */
    public function heartbeats(): array;
}
