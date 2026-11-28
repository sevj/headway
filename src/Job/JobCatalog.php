<?php

declare(strict_types=1);

namespace Headway\Job;

use Psr\Container\ContainerInterface;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedules as their owners declared them, before Headway took them over.
 *
 * @internal
 */
final readonly class JobCatalog
{
    /**
     * @param list<string> $names
     */
    public function __construct(
        private ContainerInterface $providers,
        private array $names,
        private JobDescriber $describer,
    ) {
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names;
    }

    /**
     * @return list<Job>
     */
    public function jobs(): array
    {
        $jobs = [];
        foreach ($this->entries() as [$job]) {
            $jobs[] = $job;
        }

        return $jobs;
    }

    public function find(string $jobId): ?Job
    {
        return $this->entry($jobId)[0] ?? null;
    }

    /**
     * @return array{Job, RecurringMessage}|null
     */
    public function entry(string $jobId): ?array
    {
        foreach ($this->entries() as $entry) {
            if ($entry[0]->id === $jobId) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @return iterable<array{Job, RecurringMessage}>
     */
    private function entries(): iterable
    {
        foreach ($this->names as $name) {
            $provider = $this->providers->get($name);
            \assert($provider instanceof ScheduleProviderInterface);
            foreach ($provider->getSchedule()->getRecurringMessages() as $message) {
                yield [$this->describer->describe($name, $message), $message];
            }
        }
    }
}
