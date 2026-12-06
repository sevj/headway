<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * What ExecutionBatchInterface::endedByJob() answers, counted from the executions themselves: for a store that
 * cannot count them in one query.
 *
 * @internal
 */
final class EndedByJob
{
    private const array ENDED = [ExecutionStatus::Succeeded, ExecutionStatus::Failed, ExecutionStatus::Missed, ExecutionStatus::TooLong];

    /**
     * @param iterable<Execution> $executions
     *
     * @return array<string, array{count: int, failed: int, last: \DateTimeImmutable, lastFailed: ?\DateTimeImmutable}> by job id
     */
    public static function count(iterable $executions): array
    {
        $byJob = [];
        foreach ($executions as $execution) {
            if (!\in_array($execution->status, self::ENDED, true)) {
                continue;
            }
            $at = $execution->finishedAt ?? $execution->scheduledAt;
            $entry = $byJob[$execution->jobId] ?? ['count' => 0, 'failed' => 0, 'last' => $at, 'lastFailed' => null];
            ++$entry['count'];
            $entry['last'] = max($entry['last'], $at);
            if (ExecutionStatus::Succeeded !== $execution->status) {
                ++$entry['failed'];
                $entry['lastFailed'] = max($entry['lastFailed'] ?? $at, $at);
            }
            $byJob[$execution->jobId] = $entry;
        }

        return $byJob;
    }
}
