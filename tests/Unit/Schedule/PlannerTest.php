<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Schedule;

use Headway\Execution\ExecutionStatus;
use Headway\Job\Job;
use Headway\Job\JobSource;
use Headway\Job\MissedRunPolicy;
use Headway\Job\Policies;
use Headway\Job\PolicyResolver;
use Headway\Runtime\RunJob;
use Headway\Schedule\Planner;
use Headway\Tests\Unit\StorageTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;

final class PlannerTest extends StorageTestCase
{
    private Job $job;

    protected function setUp(): void
    {
        parent::setUp();
        $this->job = new Job('command:app:import', 'default', JobSource::Code, 'app:import', new PeriodicalTrigger(60, '2026-11-28 00:00:00'));
    }

    public function testADueRunIsQueuedAndSentToTheJobTransport(): void
    {
        $sent = $this->plan(MissedRunPolicy::RunOnce, '14:06');

        self::assertCount(1, $sent);
        self::assertSame(['headway_jobs'], (array) $sent[0]->transportNames);
        $run = $sent[0]->envelope;
        self::assertInstanceOf(RunJob::class, $run);
        self::assertSame('schedule', $run->trigger);
        $execution = $this->storage->get($run->executionId);
        self::assertSame(ExecutionStatus::Scheduled, $execution?->status);
    }

    public function testAJobKeepsTheTransportsItsTaskAskedFor(): void
    {
        $this->job = new Job('service:cleanup::purge', 'default', JobSource::Code, 'cleanup', new PeriodicalTrigger(60), ['cleanup']);

        self::assertSame(['cleanup'], (array) $this->plan(MissedRunPolicy::RunOnce, '14:06')[0]->transportNames);
    }

    /**
     * A worker back at 14:06 after a stop at 13:49 replays every minute from 13:50; with a 2 min grace,
     * 13:50 to 14:03 (14 occurrences) are late and 14:04 to 14:06 are on time.
     *
     * @return iterable<string, array{MissedRunPolicy, int, int}>
     */
    public static function missedPolicies(): iterable
    {
        yield 'skip records every late one' => [MissedRunPolicy::Skip, 0, 14];
        yield 'run once catches up with the last late one' => [MissedRunPolicy::RunOnce, 1, 13];
        yield 'run all catches up with each' => [MissedRunPolicy::RunAll, 14, 0];
    }

    #[DataProvider('missedPolicies')]
    public function testRunsMissedWhileTheWorkerWasDownFollowTheJobPolicy(MissedRunPolicy $policy, int $caughtUp, int $missedCount): void
    {
        $triggers = [];
        for ($minute = 50; $minute <= 66; ++$minute) {
            foreach ($this->plan($policy, \sprintf('%02d:%02d', 13 + intdiv($minute, 60), $minute % 60)) as $message) {
                self::assertInstanceOf(RunJob::class, $message->envelope);
                $triggers[] = $message->envelope->trigger;
            }
        }

        self::assertSame($caughtUp, \count(array_keys($triggers, 'catch_up', true)));
        self::assertSame(3, \count(array_keys($triggers, 'schedule', true)));
        $missed = array_values(array_filter($this->storage->recent(), static fn ($execution): bool => ExecutionStatus::Missed === $execution->status));
        self::assertSame($missedCount, array_sum(array_map(static fn ($execution): int => $execution->missedCount, $missed)));
        self::assertLessThanOrEqual(1, \count($missed), 'consecutive misses are one record');
    }

    public function testAPausedJobSendsNothing(): void
    {
        $this->storage->pause($this->job->id, 'cli:ops');

        self::assertSame([], $this->plan(MissedRunPolicy::RunOnce, '14:06'));
        self::assertSame([], $this->storage->recent());
    }

    /**
     * @return list<RedispatchMessage>
     */
    private function plan(MissedRunPolicy $policy, string $occurrence): array
    {
        $planner = $this->planner ??= new Planner($this->storage, $this->storage, new PolicyResolver(new Policies(missed: $policy)), $this->clock);
        $at = $this->at($occurrence);
        $next = $this->job->trigger->getNextRunDate($at);

        return array_values([...$planner->plan($this->job, new MessageContext('default', 'x', $this->job->trigger, $at, $next))]);
    }

    private ?Planner $planner = null;
}
