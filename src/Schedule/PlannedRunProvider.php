<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Job\Job;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\MessageProviderInterface;

/**
 * @internal
 */
final readonly class PlannedRunProvider implements MessageProviderInterface
{
    public function __construct(
        private Job $job,
        private Planner $planner,
    ) {
    }

    public function getMessages(MessageContext $context): iterable
    {
        return $this->planner->plan($this->job, $context);
    }

    public function getId(): string
    {
        return 'headway:'.$this->job->id;
    }
}
