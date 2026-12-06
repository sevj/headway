<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * What ExecutionBatchInterface::countByHour() answers, counted from the executions themselves: for a store that
 * cannot count them in one query.
 *
 * @internal
 */
final class ByHour
{
    /** What ran or was due to: a run still queued has not happened yet, a skipped or cancelled one never will. */
    public const array COUNTED = [ExecutionStatus::Running, ExecutionStatus::Succeeded, ExecutionStatus::Failed, ExecutionStatus::Missed, ExecutionStatus::TooLong];

    /**
     * @param iterable<Execution> $executions
     *
     * @return array<string, array{0: int, 1: int}> [count, failed] by hour, "Y-m-d H" in UTC
     */
    public static function count(iterable $executions): array
    {
        $utc = new \DateTimeZone('UTC');
        $byHour = [];
        foreach ($executions as $execution) {
            if (!\in_array($execution->status, self::COUNTED, true)) {
                continue;
            }
            $hour = $execution->scheduledAt->setTimezone($utc)->format('Y-m-d H');
            $byHour[$hour] ??= [0, 0];
            ++$byHour[$hour][0];
            if (ExecutionStatus::Failed === $execution->status) {
                ++$byHour[$hour][1];
            }
        }

        return $byHour;
    }
}
