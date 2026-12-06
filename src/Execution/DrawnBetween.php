<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * What ExecutionBatchInterface::drawnBetween() answers, filtered from every execution of the period: for a store that
 * cannot leave them out in its query.
 *
 * @internal
 */
final class DrawnBetween
{
    /**
     * @param iterable<Execution> $executions in the order they were scheduled
     * @param list<string>        $quietJobs
     *
     * @return list<Execution>
     */
    public static function filter(iterable $executions, array $quietJobs): array
    {
        $quiet = array_flip($quietJobs);
        $seen = [];
        $drawn = [];
        foreach ($executions as $execution) {
            $first = !isset($seen[$execution->jobId]);
            $seen[$execution->jobId] = true;
            if ($first || !isset($quiet[$execution->jobId]) || ExecutionStatus::Succeeded !== $execution->status) {
                $drawn[] = $execution;
            }
        }

        return $drawn;
    }
}
