<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Dashboard;

use Headway\Dashboard\Home\HomeProblemView;
use Headway\Dashboard\Home\HomeRowView;
use Headway\Dashboard\Home\HomeStatusView;
use Headway\Job\Job;
use Headway\Job\JobSource;
use PHPUnit\Framework\TestCase;
use Switchyard\Ui\Chart\DayPulse;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class HomeStatusViewTest extends TestCase
{
    public function testAFailureMakesTheVerdictAndComesFirst(): void
    {
        $view = HomeStatusView::of([
            new HomeProblemView('app:report', 'Missed', self::at('12:00'), '/executions/3', 'warning'),
            new HomeProblemView('Scheduler worker', null, self::at('14:00'), '/health'),
            new HomeProblemView('app:import', 'timeout', self::at('13:00'), '/executions/1'),
        ], self::pulse(), 1, [], [], true);

        self::assertSame(HomeStatusView::FAILING, $view->state());
        self::assertSame(['app:import', 'Scheduler worker', 'app:report'], array_map(static fn (HomeProblemView $p): string => $p->label(), $view->problems()));
        self::assertSame(2, $view->verdictCount(), 'the verdict counts the failures');
        self::assertEquals(self::at('13:00'), $view->since());
        self::assertSame(0, $view->recoveredToday(), 'a job still failing was not followed by a success');
    }

    public function testALateJobAloneIsAWarning(): void
    {
        $view = HomeStatusView::of([new HomeProblemView('app:report', 'Missed', self::at('12:00'), '/executions/3', 'warning')], self::pulse(), 0, [], [], true);

        self::assertSame(HomeStatusView::LATE, $view->state());
        self::assertSame(1, $view->verdictCount());
    }

    public function testTheListsShowFiveLines(): void
    {
        $problems = array_map(static fn (int $i): HomeProblemView => new HomeProblemView('J'.$i, null, self::at('10:0'.$i), '/'.$i), range(1, 7));
        $rows = array_map(static fn (int $i): HomeRowView => new HomeRowView('R'.$i, 'Running', null, '/r'.$i, 'running'), range(1, 7));

        $view = HomeStatusView::of($problems, self::pulse(), 7, $rows, [], true);

        self::assertCount(7, $view->problems());
        self::assertSame(['J1', 'J2', 'J3', 'J4', 'J5'], array_map(static fn (HomeProblemView $p): string => $p->label(), $view->shownProblems()));
        self::assertCount(5, $view->rows());
    }

    public function testTheCalmNamesTheNextLaunchAndTheFailuresSinceRecovered(): void
    {
        $view = HomeStatusView::of([], self::pulse([10 => 2]), 0, [], [
            ['job' => self::job('later'), 'at' => self::at('15:00')],
            ['job' => self::job('sooner'), 'at' => self::at('14:30')],
        ], true);

        self::assertSame(HomeStatusView::CALM, $view->state());
        self::assertSame('sooner', $view->nextJob()?->label);
        self::assertSame(1440, $view->nextLeft());
        self::assertSame(2, $view->recoveredToday());
    }

    public function testNoJobIsEmpty(): void
    {
        $view = HomeStatusView::of([], self::pulse(), 0, [], [], false);

        self::assertSame(HomeStatusView::EMPTY, $view->state());
        self::assertNull($view->nextJob());
    }

    /**
     * @param array<int, int> $failed
     */
    private static function pulse(array $failed = []): DayPulse
    {
        return new DayPulse(self::at('14:06'), [9 => 40, 10 => 20, 11 => 12], $failed);
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-11-28 '.$time, new \DateTimeZone('UTC'));
    }

    private static function job(string $label): Job
    {
        return new Job('command:'.$label, 'default', JobSource::Code, $label, CronExpressionTrigger::fromSpec('0 * * * *'));
    }
}
