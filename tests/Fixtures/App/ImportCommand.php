<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures\App;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsCommand('app:import')]
#[AsPeriodicTask(frequency: 60, arguments: '--source=erp')]
final class ImportCommand extends Command
{
    public static bool $fail = false;

    protected function configure(): void
    {
        $this->addOption('source', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $source = $input->getOption('source');
        $output->writeln('connecting to '.(\is_string($source) ? $source : '?'));
        if (self::$fail) {
            $output->writeln('the ERP did not answer');

            return Command::FAILURE;
        }
        $output->writeln('imported 42 prices');

        return Command::SUCCESS;
    }
}
