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

    /**
     * The executions scheduled between $from and $to that ended or were missed, counted by job: what went through
     * each job's link. "last" is when the newest one ended (or was due, when it never ran).
     *
     * @return array<string, array{count: int, failed: int, last: \DateTimeImmutable, lastFailed: ?\DateTimeImmutable}> by job id
     */
    public function endedByJob(\DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /**
     * What between() answers, less the succeeded executions of the quiet jobs, except each job's first: a day's
     * timeline draws a frequent job as one band from its first run, and only its failures on it.
     *
     * @param list<string> $quietJobs
     *
     * @return list<Execution> in the order they were scheduled
     */
    public function drawnBetween(\DateTimeImmutable $from, \DateTimeImmutable $to, array $quietJobs): array;

    /**
     * The executions scheduled between $from and $to that ran or were due to (see ByHour::COUNTED), counted by
     * hour in UTC with how many of them failed: a day hour by hour, without reading its rows.
     *
     * @return array<string, array{0: int, 1: int}> [count, failed] by hour, "Y-m-d H" in UTC
     */
    public function countByHour(\DateTimeImmutable $from, \DateTimeImmutable $to): array;
}
