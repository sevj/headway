<?php

declare(strict_types=1);

namespace Headway\Execution;

interface TargetJobStoreInterface
{
    public function saveTargetJob(TargetJob $job): void;

    public function deleteTargetJob(string $name): bool;

    public function targetJob(string $name): ?TargetJob;

    /**
     * @return list<TargetJob>
     */
    public function targetJobs(): array;

    /**
     * Changes whenever a job is created, changed or deleted, so a running scheduler worker reloads them.
     */
    public function targetJobsVersion(): string;
}
