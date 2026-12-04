<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\ExecutionReader;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Tests\Unit\StorageTestCase;

final class DoctrineStorageTest extends StorageTestCase
{
    public function testARunGoesFromQueuedToFinishedWithItsDurationAndOutput(): void
    {
        $id = $this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('14:06:00'));
        $this->clock->sleep(2);
        self::assertTrue($this->storage->start($id, 'web-1:42'));
        $this->clock->sleep(3.5);
        $this->storage->finish($id, new Outcome(true, 0, 'imported 42 prices'));

        $execution = $this->storage->get($id);
        self::assertNotNull($execution);
        self::assertSame(ExecutionStatus::Succeeded, $execution->status);
        self::assertSame(3500, $execution->durationMs, 'the start is stored to the second, the end measured when it happens');
        self::assertSame('imported 42 prices', $execution->output);
        self::assertSame('web-1:42', $execution->worker);
        self::assertSame(0, $execution->exitCode);
    }

    public function testARunStartsOnlyOnce(): void
    {
        $id = $this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('14:06:00'));

        self::assertTrue($this->storage->start($id, 'web-1:42'));
        self::assertFalse($this->storage->start($id, 'web-2:7'), 'a message delivered twice is not run twice');
    }

    public function testConsecutiveMissesOfAJobAreGroupedIntoOneExecution(): void
    {
        $this->storage->recordMissed('command:app:import', 'default', $this->at('14:00'), null, 'down');
        $this->storage->recordMissed('command:app:import', 'default', $this->at('14:01'), $this->at('14:00'), 'down');
        $this->storage->recordMissed('command:app:import', 'default', $this->at('14:02'), $this->at('14:01'), 'down');
        $this->storage->recordMissed('command:app:import', 'default', $this->at('14:10'), $this->at('14:09'), 'down again');

        $missed = $this->storage->recent('command:app:import');
        self::assertCount(2, $missed);
        self::assertSame(1, $missed[0]->missedCount);
        self::assertSame(3, $missed[1]->missedCount);
        self::assertEquals($this->at('14:00'), $missed[1]->scheduledAt);
        self::assertEquals($this->at('14:02'), $missed[1]->missedUntil);
    }

    public function testAQueuedRunMarkedMissedStillStartsWhenAWorkerFinallyTakesIt(): void
    {
        $id = $this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('14:00:00'));
        $this->storage->markMissed($id, 'no worker');

        self::assertTrue($this->storage->start($id, 'web-1:42'));
        $execution = $this->storage->get($id);
        self::assertNotNull($execution);
        self::assertSame(ExecutionStatus::Running, $execution->status);
        self::assertSame('started_late', $execution->note);
    }

    public function testPauseAndResume(): void
    {
        $this->storage->pause('command:app:import', 'cli:ops');
        self::assertTrue($this->storage->isPaused('command:app:import'));
        self::assertSame(['command:app:import'], array_keys($this->storage->paused()));

        $this->storage->resume('command:app:import');
        self::assertFalse($this->storage->isPaused('command:app:import'));
        self::assertSame([], $this->storage->paused());
    }

    public function testPruneKeepsFailuresLonger(): void
    {
        $old = $this->storage->enqueue('a', 'default', Trigger::Schedule, $this->at('2026-10-01'));
        $this->storage->finish($old, new Outcome(true));
        $oldFailure = $this->storage->enqueue('a', 'default', Trigger::Schedule, $this->at('2026-10-01 00:01'));
        $this->storage->finish($oldFailure, Outcome::failure(new \RuntimeException('boom')));

        self::assertSame(1, $this->storage->prune($this->at('2026-10-29'), $this->at('2026-08-30')));
        self::assertNotNull($this->storage->get($oldFailure));
    }

    public function testSavingAnUnchangedJobOnATargetDoesNotReloadIt(): void
    {
        $job = new \Headway\Execution\TargetJob('sync_2min', 'fluxx.workflow.catalog_sync', '2 minutes', ['channel' => 'shopify']);
        $this->storage->saveTargetJob($job);
        $version = $this->storage->targetJobsVersion();

        $this->clock->sleep(5);
        $this->storage->saveTargetJob($job);
        self::assertSame($version, $this->storage->targetJobsVersion(), 'saving the same definition again changes nothing');

        $this->storage->saveTargetJob(new \Headway\Execution\TargetJob('sync_2min', 'fluxx.workflow.catalog_sync', '5 minutes', ['channel' => 'shopify']));
        self::assertNotSame($version, $this->storage->targetJobsVersion());
    }

    public function testIntervalsRunAtFixedTimesWheneverTheScheduleIsBuilt(): void
    {
        $provider = new \Symfony\Component\Scheduler\Trigger\CallbackMessageProvider(static fn (): array => []);
        $trigger = \Headway\Job\ScheduleExpression::recurring('2 minutes', $provider)->getTrigger();

        self::assertSame('14:08:00', $trigger->getNextRunDate($this->at('14:06:17'))?->format('H:i:s'));
    }

    public function testAJobOnATargetKeepsItsJitterAndEnvironments(): void
    {
        $this->storage->saveTargetJob(new \Headway\Execution\TargetJob('sync', 'fluxx.workflow.catalog_sync', '0 * * * *', [], new \Headway\Job\Policies(maxDuration: 300, jitter: 20, environments: ['prod', 'staging'])));

        $policies = $this->storage->targetJob('sync')?->policies;
        self::assertSame(20, $policies?->jitter);
        self::assertSame(['prod', 'staging'], $policies->environments);
        self::assertSame(300, $policies->maxDuration);
        self::assertSame($policies->environments, $this->storage->policiesFor('screen:sync')?->environments);
    }

    public function testSetupIsIdempotent(): void
    {
        self::assertSame([], $this->storage->setupSql());
    }

    public function testTheLastRunsOfSeveralJobsAreReadTogetherAsTheyAreOneByOne(): void
    {
        foreach (['-3 minutes', '-1 minute', '-2 minutes'] as $at) {
            $this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at($at));
            $this->storage->enqueue('command:app:export', 'default', Trigger::Schedule, $this->at($at));
        }

        $recent = $this->storage->recentOfEach(['command:app:import', 'command:app:export', 'command:app:never'], 2);

        self::assertEquals($this->storage->recent('command:app:import', 2), $recent['command:app:import']);
        self::assertEquals($this->storage->recent('command:app:export', 2), $recent['command:app:export']);
        self::assertArrayNotHasKey('command:app:never', $recent);
        self::assertSame([], $this->storage->recentOfEach([], 2));
    }

    public function testExecutionsAreReadTogetherUntilTheReaderIsReset(): void
    {
        $first = $this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('-1 minute'));
        $second = $this->storage->enqueue('command:app:export', 'default', Trigger::Schedule, $this->at('-1 minute'));
        $reader = new ExecutionReader($this->storage);

        $reader->preload([$first, $second, 'unknown']);
        self::assertSame('command:app:import', $reader->get($first)?->jobId);
        self::assertNull($reader->get('unknown'));

        $this->storage->cancel($second, 'stopped');
        self::assertSame(ExecutionStatus::Scheduled, $reader->get($second)?->status, 'what was read is kept for the request');
        $reader->reset();
        self::assertSame(ExecutionStatus::Cancelled, $reader->get($second)?->status);
    }
}
