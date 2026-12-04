<?php

declare(strict_types=1);

namespace Headway\Job;

use Psr\Container\ContainerInterface;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The schedules as their owners declared them, before Headway took them over. The jobs are gathered once per
 * request (a page names many, and those created in the screens are read from the database); entry(), which runs
 * a job, always reads them again.
 *
 * @internal
 */
final class JobCatalog implements ResetInterface
{
    /** @var list<Job>|null */
    private ?array $jobs = null;

    /**
     * @param list<string> $names
     */
    public function __construct(
        private readonly ContainerInterface $providers,
        private readonly array $names,
        private readonly JobDescriber $describer,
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
        if (null === $this->jobs) {
            $this->jobs = [];
            foreach ($this->entries() as [$job]) {
                $this->jobs[] = $job;
            }
        }

        return $this->jobs;
    }

    public function find(string $jobId): ?Job
    {
        return array_find($this->jobs(), static fn (Job $job): bool => $job->id === $jobId);
    }

    public function reset(): void
    {
        $this->jobs = null;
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
