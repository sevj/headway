<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\JobStateStoreInterface;
use Headway\Job\JobCatalog;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:pause', 'Pause a job until it is resumed')]
final readonly class PauseCommand
{
    public function __construct(
        private JobCatalog $catalog,
        private JobStateStoreInterface $states,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The job id, as headway:list shows it')] string $job): int
    {
        if (null === $this->catalog->find($job)) {
            $io->error(\sprintf('No job "%s". Run headway:list to see the job ids.', $job));

            return Command::FAILURE;
        }

        $this->states->pause($job, 'cli:'.get_current_user());
        $io->success(\sprintf('"%s" is paused: its scheduled runs are skipped until headway:resume.', $job));

        return Command::SUCCESS;
    }
}
