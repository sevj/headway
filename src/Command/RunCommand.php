<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\Trigger;
use Headway\Job\JobCatalog;
use Headway\Schedule\Planner;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * @internal
 */
#[AsCommand('headway:run', 'Run a job now, recorded as a manual run')]
final readonly class RunCommand
{
    public function __construct(
        private JobCatalog $catalog,
        private Planner $planner,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The job id, as headway:list shows it')] string $job): int
    {
        $found = $this->catalog->find($job);
        if (null === $found) {
            $io->error(\sprintf('No job "%s". Run headway:list to see the job ids.', $job));

            return Command::FAILURE;
        }

        $message = $this->planner->send($found, $this->clock->now(), Trigger::Manual, 'cli:'.get_current_user());
        $this->bus->dispatch($message);
        $io->success(\sprintf('Sent "%s" to %s.', $found->id, implode(', ', (array) $message->transportNames)));

        return Command::SUCCESS;
    }
}
