<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Job\JobCatalog;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:list', 'List the jobs with their next run and last status')]
final readonly class ListCommand
{
    public function __construct(
        private JobCatalog $catalog,
        private ExecutionStoreInterface $executions,
        private JobStateStoreInterface $states,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = $this->clock->now();
        $paused = $this->states->paused();
        $rows = [];
        foreach ($this->catalog->jobs() as $job) {
            $last = $this->executions->lastOf($job->id);
            $next = $job->nextRuns($now, 1)[0] ?? null;
            $rows[] = [
                $job->id,
                $job->schedule.' · '.$job->source->value,
                $job->schedule(),
                isset($paused[$job->id]) ? 'paused' : ($next?->format('Y-m-d H:i:s') ?? '—'),
                null === $last ? '—' : $last->status->value.' at '.$last->scheduledAt->format('Y-m-d H:i:s'),
            ];
        }

        if ([] === $rows) {
            $io->warning('No job: no Symfony schedule declares a task Headway reads.');

            return Command::SUCCESS;
        }

        $io->table(['Job', 'Schedule · source', 'When', 'Next run', 'Last run'], $rows);

        return Command::SUCCESS;
    }
}
