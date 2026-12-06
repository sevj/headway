<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobLocks;
use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\Note;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Execution\WorkerName;
use Headway\Job\JobCatalog;
use Headway\Job\OverlapPolicy;
use Headway\Job\PolicyResolver;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Runs in the job worker: applies the overlap policy, runs the job and records its execution.
 *
 * @internal
 */
final readonly class RunJobHandler
{
    public function __construct(
        private JobCatalog $schedules,
        private ExecutionStoreInterface $executions,
        private JobStateStoreInterface $states,
        private PolicyResolver $policies,
        private MessageRunner $runner,
        private MessageBusInterface $bus,
        private ?LockFactory $locks = null,
        private string $transport = 'headway_jobs',
        private int $waitDelay = 30,
        private ?ExecutionInProgress $inProgress = null,
        private ?JobLocks $jobLocks = null,
    ) {
    }

    public function __invoke(RunJob $run): void
    {
        $entry = $this->schedules->entry($run->jobId);
        if (null === $entry) {
            $this->executions->finish($run->executionId, Outcome::failure(new \LogicException(\sprintf('No schedule declares the job "%s" any more.', $run->jobId))));

            return;
        }
        [$job, $message] = $entry;

        if (Trigger::Manual->value !== $run->trigger && $this->states->isPaused($job->id)) {
            $this->executions->cancel($run->executionId, Note::PAUSED_WHILE_QUEUED);

            return;
        }

        $policies = $this->policies->for($job->id);
        $lock = null;
        $owner = null;
        $ttl = max(3600, 2 * ($policies->maxDuration ?? 0));
        if (OverlapPolicy::Allow !== $policies->overlap && null !== $this->jobLocks) {
            if (!$this->jobLocks->acquire($job->id, $run->executionId, $ttl)) {
                $this->overlapping($run, $policies->overlap, [] === $job->transports ? [$this->transport] : $job->transports);

                return;
            }
            $owner = $this->jobLocks;
        } elseif (OverlapPolicy::Allow !== $policies->overlap && null !== $this->locks) {
            $lock = $this->locks->createLock('headway.job.'.$job->id, $ttl, false);
            if (!$lock->acquire()) {
                $this->overlapping($run, $policies->overlap, [] === $job->transports ? [$this->transport] : $job->transports);

                return;
            }
        }

        try {
            if (OverlapPolicy::Allow !== $policies->overlap && $this->stillFollowing($job->id)) {
                $this->overlapping($run, $policies->overlap, [] === $job->transports ? [$this->transport] : $job->transports);

                return;
            }
            if (!$this->executions->start($run->executionId, WorkerName::current())) {
                return;
            }
            $this->inProgress?->start($run->executionId, $job->id);
            try {
                $outcome = $this->runner->run($run->executionId, $job->schedule, $message, $run->scheduledAt, $run->parameters);
            } finally {
                $this->inProgress?->end();
            }
            if (null !== $outcome->started) {
                $this->executions->attachStarted($run->executionId, $outcome->started);
            } else {
                $this->executions->finish($run->executionId, $outcome);
            }
        } finally {
            $this->release($lock);
            $owner?->release($job->id, $run->executionId);
        }
    }

    /**
     * @param list<string> $transports
     */
    private function overlapping(RunJob $run, OverlapPolicy $policy, array $transports): void
    {
        if (OverlapPolicy::Wait === $policy) {
            $this->bus->dispatch(new RedispatchMessage(Envelope::wrap($run, [new DelayStamp($this->waitDelay * 1000)]), $transports));

            return;
        }

        $this->executions->skipOverlap($run->executionId, Note::OVERLAP);
    }

    /**
     * A job that started work in another product is still going until that work ends.
     */
    private function stillFollowing(string $jobId): bool
    {
        foreach ($this->executions->followingStarted() as $execution) {
            if ($execution->jobId === $jobId) {
                return true;
            }
        }

        return false;
    }

    private function release(?LockInterface $lock): void
    {
        $lock?->release();
    }
}
