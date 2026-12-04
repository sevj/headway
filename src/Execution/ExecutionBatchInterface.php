<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * What an execution store can read for several executions or jobs at once. Optional, next to
 * ExecutionStoreInterface: without it they are read one by one (see ExecutionReader).
 *
 * @internal
 */
interface ExecutionBatchInterface
{
    /**
     * @param list<string> $executionIds
     *
     * @return array<string, Execution> by id, the unknown ones left out
     */
    public function getEach(array $executionIds): array;

    /**
     * What recent() answers for each job.
     *
     * @param list<string> $jobIds
     *
     * @return array<string, list<Execution>> by job id, newest first; a job that never ran may be left out
     */
    public function recentOfEach(array $jobIds, int $limit): array;
}
