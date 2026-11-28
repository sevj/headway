<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\JobStateStoreInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:resume', 'Resume a paused job')]
final readonly class ResumeCommand
{
    public function __construct(
        private JobStateStoreInterface $states,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The job id, as headway:list shows it')] string $job): int
    {
        if (!$this->states->isPaused($job)) {
            $io->note(\sprintf('"%s" is not paused.', $job));

            return Command::SUCCESS;
        }

        $this->states->resume($job);
        $io->success(\sprintf('"%s" runs on its schedule again.', $job));

        return Command::SUCCESS;
    }
}
