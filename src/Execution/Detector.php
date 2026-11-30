<?php

declare(strict_types=1);

namespace Headway\Execution;

use Headway\Job\PolicyResolver;
use Headway\Job\TargetRegistry;
use Psr\Clock\ClockInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Schedule\TargetStatus;

/**
 * Finds runs that never started and runs past their maximum duration, and takes back the locks of jobs whose
 * worker stopped mid-run.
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
        private TargetRegistry $targets = new TargetRegistry(),
        private ?JobLocks $locks = null,
    ) {
    }

    /**
     * @return array{missed: int, too_long: int, ended: int, lost: int}
     */
    public function detect(): array
    {
        $now = $this->clock->now();
        $found = ['missed' => 0, 'too_long' => 0, 'ended' => 0, 'lost' => $this->locks?->sweep() ?? 0];

        foreach ($this->executions->followingStarted() as $execution) {
            if ($this->follow($execution)) {
                ++$found['ended'];
            }
        }

        foreach ($this->executions->queuedBefore($now->modify(\sprintf('-%d seconds', $this->grace))) as $execution) {
            $this->executions->markMissed($execution->id, Note::make(Note::NOT_PICKED_UP, $this->grace));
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

    public function targetFinished(ObjectReference $started): int
    {
        $ended = 0;
        foreach ($this->executions->followingStarted() as $execution) {
            if ((string) $started === $execution->startedRef && $this->follow($execution)) {
                ++$ended;
            }
        }

        return $ended;
    }

    private function follow(Execution $execution): bool
    {
        $reference = $execution->startedRef ?? '';
        try {
            $status = $this->targets->status(ObjectReference::fromString($reference));
        } catch (\InvalidArgumentException) {
            $status = null;
        }

        return match ($status) {
            TargetStatus::Succeeded => $this->end($execution, new Outcome(true)),
            TargetStatus::Failed => $this->end($execution, new Outcome(false, note: Note::make(Note::TARGET_FAILED, $reference))),
            TargetStatus::Cancelled => $this->cancel($execution, Note::make(Note::TARGET_CANCELLED, $reference)),
            TargetStatus::Running => false,
            null => $this->cancel($execution, Note::make(Note::TARGET_UNKNOWN, $reference)),
        };
    }

    private function end(Execution $execution, Outcome $outcome): bool
    {
        $this->executions->finish($execution->id, $outcome);

        return true;
    }

    private function cancel(Execution $execution, string $note): bool
    {
        $this->executions->cancel($execution->id, $note);

        return true;
    }
}
