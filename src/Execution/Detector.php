<?php

declare(strict_types=1);

namespace Headway\Execution;

use Headway\Job\PolicyResolver;
use Psr\Clock\ClockInterface;

/**
 * Finds runs that never started and runs past their maximum duration.
 *
 * @internal
 */
final readonly class Detector
{
    public function __construct(
        private ExecutionStoreInterface $executions,
        private PolicyResolver $policies,
        private ClockInterface $clock,
        private int $grace = 120,
    ) {
    }

    /**
     * @return array{missed: int, too_long: int}
     */
    public function detect(): array
    {
        $now = $this->clock->now();
        $found = ['missed' => 0, 'too_long' => 0];

        foreach ($this->executions->queuedBefore($now->modify(\sprintf('-%d seconds', $this->grace))) as $execution) {
            $this->executions->markMissed($execution->id, \sprintf('no worker took it from the queue within %d s', $this->grace));
            ++$found['missed'];
        }

        foreach ($this->executions->running() as $execution) {
            $max = $this->policies->for($execution->jobId)->maxDuration;
            if (ExecutionStatus::Running === $execution->status && null !== $max && null !== $execution->startedAt && $execution->startedAt->modify(\sprintf('+%d seconds', $max)) < $now) {
                $this->executions->markOverran($execution->id);
                ++$found['too_long'];
            }
        }

        return $found;
    }
}
