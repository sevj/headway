<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\ExecutionStoreInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:prune', 'Delete executions older than the retention period')]
final readonly class PruneCommand
{
    public function __construct(
        private ExecutionStoreInterface $executions,
        private ClockInterface $clock,
        private int $days = 30,
        private int $failureDays = 90,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = $this->clock->now();
        $deleted = $this->executions->prune($now->modify(\sprintf('-%d days', $this->days)), $now->modify(\sprintf('-%d days', $this->failureDays)));
        $io->writeln(\sprintf('%d execution%s deleted.', $deleted, 1 === $deleted ? '' : 's'));

        return Command::SUCCESS;
    }
}
