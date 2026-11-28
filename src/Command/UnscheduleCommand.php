<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\TargetJobStoreInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:unschedule', 'Delete a job created on a schedulable target; its history is kept')]
final readonly class UnscheduleCommand
{
    public function __construct(
        private TargetJobStoreInterface $jobs,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Name of the job')] string $name): int
    {
        if (!$this->jobs->deleteTargetJob($name)) {
            $io->error(\sprintf('No job named "%s" was created on a target.', $name));

            return Command::FAILURE;
        }

        $io->success(\sprintf('"%s" is deleted.', $name));

        return Command::SUCCESS;
    }
}
