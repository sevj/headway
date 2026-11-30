<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Dashboard;

use Headway\Dashboard\Home\HomeProblemView;
use Headway\Dashboard\Home\HomeStatusView;
use Headway\Execution\Execution;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\Trigger;
use Headway\Job\Job;
use Headway\Job\JobSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class HomeStatusViewTest extends TestCase
{
    public function testAFailureWinsOverARunAndTheOldestLeadsTheButton(): void
    {
        $view = HomeStatusView::of([
            new HomeProblemView('Scheduler worker', null, self::at('14:00'), '/health', '/health'),
            new HomeProblemView('app:import', 'timeout', self::at('13:00'), '/executions/1', '/executions?status=failed'),
        ], [['execution' => self::execution('13:58'), 'job' => null]], [], true, self::at('14:06'));

        self::assertSame(HomeStatusView::FAILING, $view->state());
        self::assertSame(['app:import', 'Scheduler worker'], array_map(static fn (HomeProblemView $p): string => $p->label(), $view->problems()));
        self::assertEquals(self::at('13:00'), $view->failingSince());
        self::assertSame('/executions?status=failed', $view->screen());
    }

    public function testARunGoingOnNamesTheLatestStarted(): void
    {
        $job = self::job('app:import');
        $view = HomeStatusView::of([], [
            ['execution' => self::execution('13:50', 'old'), 'job' => null],
            ['execution' => self::execution('14:01', 'new'), 'job' => $job],
        ], [], true, self::at('14:06'));

        self::assertSame(HomeStatusView::RUNNING, $view->state());
        self::assertSame('new', $view->run()?->id);
        self::assertSame('app:import', $view->runLabel());
        self::assertSame(300, $view->runSeconds());
        self::assertSame(2, $view->runningCount());
    }

    public function testTheCalmNamesTheNextLaunch(): void
    {
        $view = HomeStatusView::of([], [], [
            ['job' => self::job('later'), 'at' => self::at('15:00')],
            ['job' => self::job('sooner'), 'at' => self::at('14:30')],
        ], true, self::at('14:06'));

        self::assertSame(HomeStatusView::CALM, $view->state());
        self::assertSame('sooner', $view->nextJob()?->label);
        self::assertSame(1440, $view->nextLeft());
    }

    public function testNoJobIsEmpty(): void
    {
        $view = HomeStatusView::of([], [], [], false, self::at('14:06'));

        self::assertSame(HomeStatusView::EMPTY, $view->state());
        self::assertNull($view->nextJob());
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-11-28 '.$time, new \DateTimeZone('UTC'));
    }

    private static function execution(string $started, string $id = 'run'): Execution
    {
        return new Execution($id, 'command:app:import', 'default', Trigger::Schedule, ExecutionStatus::Running, self::at($started), self::at($started), startedAt: self::at($started));
    }

    private static function job(string $label): Job
    {
        return new Job('command:'.$label, 'default', JobSource::Code, $label, CronExpressionTrigger::fromSpec('0 * * * *'));
    }
}
