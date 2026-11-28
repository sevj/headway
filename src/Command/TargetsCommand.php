<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Job\TargetRegistry;
use Switchyard\Contracts\Schedule\TargetParameter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('headway:targets', 'List what the installed products and the application let you schedule')]
final readonly class TargetsCommand
{
    public function __construct(
        private TargetRegistry $targets,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $rows = array_map(static fn ($target): array => [
            $target->id,
            $target->label,
            implode(', ', array_map(static fn (TargetParameter $parameter): string => $parameter->name.($parameter->required ? '*' : ''), $target->parameters)) ?: '—',
        ], $this->targets->targets());

        if ([] === $rows) {
            $io->warning('No installed product offers schedulable targets.');

            return Command::SUCCESS;
        }

        $io->table(['Target', 'Label', 'Parameters'], $rows);

        return Command::SUCCESS;
    }
}
