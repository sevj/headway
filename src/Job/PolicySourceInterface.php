<?php

declare(strict_types=1);

namespace Headway\Job;

/**
 * Policies stored with a job, for the jobs created from the screens or the console.
 *
 * @internal
 */
interface PolicySourceInterface
{
    public function policiesFor(string $jobId): ?Policies;
}
