<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Job\JobCatalog;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:next', 'Show the next run times of a job')]
final readonly class NextCommand
{
    public function __construct(
        private JobCatalog $catalog,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The job id, as headway:list shows it')] string $job,
        #[Option('How many run times to show')] int $count = 10,
    ): int {
        $found = $this->catalog->find($job);
        if (null === $found) {
            $io->error(\sprintf('No job "%s". Run headway:list to see the job ids.', $job));

            return Command::FAILURE;
        }

        $io->writeln(\sprintf('<info>%s</info> · %s', $found->id, $found->schedule()));
        $io->listing(array_map(static fn (\DateTimeImmutable $run): string => $run->format('D Y-m-d H:i:s T'), $found->nextRuns($this->clock->now(), max(1, $count))));

        return Command::SUCCESS;
    }
}
