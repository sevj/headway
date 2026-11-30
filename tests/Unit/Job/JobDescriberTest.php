<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Job;

use Headway\Job\JobDescriber;
use Headway\Job\JobSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;
use Symfony\Component\Scheduler\RecurringMessage;

final class JobDescriberTest extends TestCase
{
    public function testACommandIsNamedByItsInputWhateverItsSchedule(): void
    {
        $describer = new JobDescriber();
        $daily = $describer->describe('default', RecurringMessage::cron('0 6 * * *', new RunCommandMessage('app:import --source=erp')));
        $hourly = $describer->describe('default', RecurringMessage::every('1 hour', new RunCommandMessage('app:import --source=erp')));

        self::assertSame('command:app:import --source=erp', $daily->id);
        self::assertSame($daily->id, $hourly->id);
        self::assertSame(JobSource::Code, $daily->source);
        self::assertSame([], $daily->transports);
    }

    public function testAServiceMethodKeepsTheTransportsItsTaskNamed(): void
    {
        $job = (new JobDescriber())->describe('default', RecurringMessage::cron('0 6 * * *', new RedispatchMessage(new ServiceCallMessage('app.cleanup', 'purge'), 'cleanup')));

        self::assertSame('service:app.cleanup::purge', $job->id);
        self::assertSame(['cleanup'], $job->transports);
    }

    public function testHeadwaysOwnScheduleHoldsProductTasks(): void
    {
        $job = (new JobDescriber())->describe('headway', RecurringMessage::cron('* * * * *', new RunCommandMessage('headway:detect')));

        self::assertSame(JobSource::Product, $job->source);
        self::assertSame('command:headway:detect', $job->id, 'the id stays, so the history does not move');
        self::assertSame('Headway · follow the runs', $job->label, 'named like the tasks of the products');
    }

    public function testNextRuns(): void
    {
        $job = (new JobDescriber())->describe('default', RecurringMessage::cron('0 6 * * *', new RunCommandMessage('app:import'), 'UTC'));

        $runs = $job->nextRuns(new \DateTimeImmutable('2026-11-28 14:06', new \DateTimeZone('UTC')), 2);
        self::assertSame(['2026-11-29 06:00', '2026-11-30 06:00'], array_map(static fn (\DateTimeImmutable $run): string => $run->format('Y-m-d H:i'), $runs));
    }
}
