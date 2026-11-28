<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\Note;
use Headway\Execution\Trigger;
use Headway\Job\Job;
use Headway\Job\MissedRunPolicy;
use Headway\Job\PolicyResolver;
use Headway\Runtime\RunJob;
use Headway\Runtime\RunJobHandler;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;

/**
 * Runs in the scheduler worker: decides what a due occurrence becomes and sends the work away.
 *
 * @internal
 */
final class Planner
{
    /**
     * @var array<string, \DateTimeImmutable>
     */
    private array $previous = [];

    public function __construct(
        private readonly ExecutionStoreInterface $executions,
        private readonly JobStateStoreInterface $states,
        private readonly PolicyResolver $policies,
        private readonly ClockInterface $clock,
        private readonly string $transport = 'headway_jobs',
        private readonly int $grace = 120,
        private readonly ?RunJobHandler $inlineRunner = null,
    ) {
    }

    /**
     * @return iterable<RedispatchMessage>
     */
    public function plan(Job $job, MessageContext $context): iterable
    {
        $previous = $this->previous[$job->id] ?? null;
        $this->previous[$job->id] = $context->triggeredAt;

        if ($this->states->isPaused($job->id)) {
            return;
        }

        $now = $this->clock->now();
        $late = $context->triggeredAt < $now->modify(\sprintf('-%d seconds', $this->grace));
        $trigger = Trigger::Schedule;

        if ($late) {
            $policy = $this->policies->for($job->id)->missed;
            $last = null === $context->nextTriggerAt || $context->nextTriggerAt >= $now->modify(\sprintf('-%d seconds', $this->grace));
            if (MissedRunPolicy::Skip === $policy || (MissedRunPolicy::RunOnce === $policy && !$last)) {
                $this->executions->recordMissed($job->id, $job->schedule, $context->triggeredAt, $previous, Note::WORKER_DOWN);

                return;
            }
            $trigger = Trigger::CatchUp;
        }

        if ($job->inline && null !== $this->inlineRunner) {
            $executionId = $this->executions->enqueue($job->id, $job->schedule, $trigger, $context->triggeredAt);
            ($this->inlineRunner)(new RunJob($executionId, $job->id, $job->schedule, $context->triggeredAt, $trigger->value));

            return;
        }

        yield $this->send($job, $context->triggeredAt, $trigger);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function send(Job $job, \DateTimeImmutable $scheduledAt, Trigger $trigger, ?string $operator = null, array $parameters = []): RedispatchMessage
    {
        $executionId = $this->executions->enqueue($job->id, $job->schedule, $trigger, $scheduledAt, $operator, $parameters);

        return new RedispatchMessage(
            new RunJob($executionId, $job->id, $job->schedule, $scheduledAt, $trigger->value, $parameters),
            [] === $job->transports ? $this->transport : $job->transports,
        );
    }
}
