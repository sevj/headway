<?php

declare(strict_types=1);

namespace Headway\Command;

use Headway\Execution\TargetJob;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Job\MissedRunPolicy;
use Headway\Job\OverlapPolicy;
use Headway\Job\Policies;
use Headway\Job\ScheduleExpression;
use Headway\Job\TargetRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Trigger\CallbackMessageProvider;

/**
 * @internal
 */
#[AsCommand('headway:schedule', 'Create or change a job that starts a schedulable target (see headway:targets)')]
final readonly class ScheduleCommand
{
    public function __construct(
        private TargetRegistry $targets,
        private TargetJobStoreInterface $jobs,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<string> $param
     * @param list<string> $environment
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Name of the job: lower-case letters, digits, "_", "." and "-"')] string $name,
        #[Argument('The target to start, as headway:targets shows it')] string $target,
        #[Argument('A cron expression ("0 6 * * *") or an interval ("2 minutes")')] string $schedule,
        #[Option('A parameter as key=value; repeat it for several')] array $param = [],
        #[Option('skip, wait or allow')] string $overlap = 'skip',
        #[Option('skip, run_once or run_all')] string $missed = 'run_once',
        #[Option('Seconds after which a run is flagged too long')] ?int $maxDuration = null,
        #[Option('Timezone of a cron expression')] ?string $timezone = null,
        #[Option('Seconds: each run starts after a random delay up to this')] int $jitter = 0,
        #[Option('A kernel environment the job runs in; repeat it for several, none for every one')] array $environment = [],
    ): int {
        if (null === $this->targets->find($target)) {
            $io->error(\sprintf('No installed product offers the target "%s". Run headway:targets.', $target));

            return Command::FAILURE;
        }

        $parameters = [];
        foreach ($param as $pair) {
            if (!str_contains($pair, '=')) {
                $io->error(\sprintf('"%s" is not key=value.', $pair));

                return Command::INVALID;
            }
            [$key, $value] = explode('=', $pair, 2);
            $parameters[$key] = $value;
        }

        try {
            $next = ScheduleExpression::recurring($schedule, new CallbackMessageProvider(static fn (): array => []), $timezone)->getTrigger()->getNextRunDate($this->clock->now());
            $job = new TargetJob($name, $target, $schedule, $parameters, new Policies(OverlapPolicy::from($overlap), MissedRunPolicy::from($missed), $maxDuration, max(0, $jitter), array_values(array_filter(array_map(strval(...), $environment)))), $timezone, 'cli:'.get_current_user());
        } catch (\Throwable $error) {
            $io->error($error->getMessage());

            return Command::INVALID;
        }

        $this->jobs->saveTargetJob($job);
        $io->success(\sprintf('"%s" starts %s, next at %s. A running scheduler worker picks it up within a few seconds.', $job->jobId(), $target, $next?->format('Y-m-d H:i:s T') ?? 'never'));

        return Command::SUCCESS;
    }
}
