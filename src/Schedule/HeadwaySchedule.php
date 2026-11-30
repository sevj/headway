<?php

declare(strict_types=1);

namespace Headway\Schedule;

use Headway\Execution\TargetJobStoreInterface;
use Headway\Job\JobSource;
use Headway\Job\NamedMessageProvider;
use Headway\Job\ScheduleExpression;
use Headway\Job\StartTarget;
use Switchyard\Contracts\Schedule\RecurringTaskProviderInterface;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Headway's own schedule: its maintenance, the maintenance tasks the installed products declare, the
 * targets the configuration schedules (headway.schedule) and the jobs created on schedulable targets in
 * the screens. Taken over like any host schedule, so every run is recorded.
 *
 * @internal
 */
final readonly class HeadwaySchedule implements ScheduleProviderInterface, RefreshableScheduleInterface
{
    /** The id of a job the configuration declares: "config:wholesale_stock_sync". */
    public const string CONFIG_PREFIX = 'config:';

    /**
     * @param iterable<RecurringTaskProviderInterface>                                                                                   $taskProviders
     * @param array<string, array{enabled?: ?bool, schedule?: ?string}>                                                                  $taskOverrides keyed by task id
     * @param array<string, array{target: string, schedule: string, parameters: array<string, string|int|bool|null>, timezone: ?string}> $configJobs    keyed by job name
     */
    public function __construct(
        private iterable $taskProviders = [],
        private array $taskOverrides = [],
        private ?TargetJobStoreInterface $targetJobs = null,
        private array $configJobs = [],
    ) {
    }

    public function getSchedule(): Schedule
    {
        $schedule = (new Schedule())->add(
            RecurringMessage::cron('* * * * *', new RunCommandMessage('headway:detect')),
            RecurringMessage::cron('17 3 * * *', new RunCommandMessage('headway:prune')),
        );

        foreach ($this->taskProviders as $provider) {
            foreach ($provider->recurringTasks() as $task) {
                $override = $this->taskOverrides[$task->id] ?? [];
                if (!($override['enabled'] ?? $task->enabledByDefault)) {
                    continue;
                }
                $schedule->add(ScheduleExpression::recurring(
                    $override['schedule'] ?? $task->schedule,
                    new NamedMessageProvider('task:'.$task->id, $task->label, new RunCommandMessage($task->command), JobSource::Product),
                ));
            }
        }

        foreach ($this->configJobs as $name => $job) {
            $schedule->add(ScheduleExpression::recurring(
                $job['schedule'],
                new NamedMessageProvider(self::CONFIG_PREFIX.$name, $name, new StartTarget($job['target'], $job['parameters']), JobSource::Code),
                $job['timezone'],
            ));
        }

        foreach ($this->targetJobs?->targetJobs() ?? [] as $job) {
            $schedule->add(ScheduleExpression::recurring(
                $job->schedule,
                new NamedMessageProvider($job->jobId(), $job->name, new StartTarget($job->targetId, $job->parameters), JobSource::Screens),
                $job->timezone,
            ));
        }

        return $schedule;
    }

    public function version(): string
    {
        return $this->targetJobs?->targetJobsVersion() ?? '';
    }
}
