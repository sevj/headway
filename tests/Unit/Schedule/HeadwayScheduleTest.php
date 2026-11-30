<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Schedule;

use Headway\Job\JobDescriber;
use Headway\Job\JobSource;
use Headway\Job\StartTarget;
use Headway\Schedule\HeadwaySchedule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;

final class HeadwayScheduleTest extends TestCase
{
    public function testATargetTheConfigurationSchedulesIsAJobDeclaredInTheCode(): void
    {
        $schedule = (new HeadwaySchedule(configJobs: [
            'wholesale_stock_sync' => ['target' => 'fluxx.workflow.wholesale_stock_sync', 'schedule' => '2 minutes', 'parameters' => ['since' => 'yesterday'], 'timezone' => null],
        ]))->getSchedule();

        $jobs = [];
        foreach ($schedule->getRecurringMessages() as $message) {
            $job = (new JobDescriber())->describe(HeadwaySchedule::CONFIG_PREFIX, $message);
            $jobs[$job->id] = [$job, $message];
        }

        self::assertArrayHasKey('config:wholesale_stock_sync', $jobs);
        [$job, $message] = $jobs['config:wholesale_stock_sync'];
        self::assertSame(JobSource::Code, $job->source, 'shown with the jobs declared in the code');
        self::assertSame('wholesale_stock_sync', $job->label);

        $context = new MessageContext('headway', $message->getId(), $message->getTrigger(), new \DateTimeImmutable());
        $started = iterator_to_array($message->getMessages($context), false)[0] ?? null;
        self::assertInstanceOf(StartTarget::class, $started);
        self::assertSame('fluxx.workflow.wholesale_stock_sync', $started->targetId);
        self::assertSame(['since' => 'yesterday'], $started->parameters);
    }
}
