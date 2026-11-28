<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures\App;

use Headway\Attribute\AsSchedulableCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:reindex')]
#[AsSchedulableCommand(label: 'Reindex the search', options: [
    'index' => ['label' => 'Index', 'choices' => ['products', 'orders'], 'required' => true],
    'full' => ['type' => 'boolean'],
    'since',
])]
final class ReindexCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('index', null, InputOption::VALUE_REQUIRED)
            ->addOption('full', null, InputOption::VALUE_NONE)
            ->addOption('since', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $index = $input->getOption('index');
        $since = $input->getOption('since');
        $output->writeln(\sprintf('reindexed %s%s%s', \is_string($index) ? $index : '?', $input->getOption('full') ? ' (full)' : '', \is_string($since) ? ' since '.$since : ''));

        return Command::SUCCESS;
    }
}
