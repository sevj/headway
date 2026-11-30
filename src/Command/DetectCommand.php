<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\Detector;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:detect', 'Flag runs that never started and runs past their maximum duration')]
final readonly class DetectCommand
{
    public function __construct(
        private Detector $detector,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $found = $this->detector->detect();
        $io->writeln(\sprintf('%d missed, %d too long, %d followed to their end, %d locks taken back.', $found['missed'], $found['too_long'], $found['ended'], $found['lost']));

        return Command::SUCCESS;
    }
}
