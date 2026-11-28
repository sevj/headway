<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Health\HealthCheck;
use Headway\Health\HealthChecks;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:health', 'Show the Headway health checks; fails when one is critical')]
final readonly class HealthCommand
{
    public function __construct(
        private HealthChecks $checks,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $critical = false;
        $rows = [];
        foreach ($this->checks->all() as $check) {
            $critical = $critical || HealthCheck::CRITICAL === $check->status;
            $rows[] = [$check->status, $check->label, $check->detail];
        }
        $io->table(['Status', 'Check', 'Detail'], $rows);

        return $critical ? Command::FAILURE : Command::SUCCESS;
    }
}
