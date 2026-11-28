<?php

declare(strict_types=1);

namespace Headway\Job;

use Symfony\Component\Scheduler\Trigger\TriggerInterface;

final readonly class Job
{
    /**
     * @param list<string> $transports the transports the job's own schedule entry asked for, empty for Headway's default
     * @param bool         $inline     runs in the scheduler worker: Headway's own tasks, which watch the job transport
     */
    public function __construct(
        public string $id,
        public string $schedule,
        public JobSource $source,
        public string $label,
        public TriggerInterface $trigger,
        public array $transports = [],
        public bool $inline = false,
    ) {
    }

    public function schedule(): string
    {
        return (string) $this->trigger;
    }

    /**
     * @return list<\DateTimeImmutable>
     */
    public function nextRuns(\DateTimeImmutable $from, int $count): array
    {
        $runs = [];
        $time = $from;
        while (\count($runs) < $count && null !== $time = $this->trigger->getNextRunDate($time)) {
            $runs[] = $time;
        }

        return $runs;
    }
}
