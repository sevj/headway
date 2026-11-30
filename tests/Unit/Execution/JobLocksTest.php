<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\ExecutionStatus;
use Headway\Execution\JobLocks;
use Headway\Execution\Note;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Tests\Unit\StorageTestCase;

final class JobLocksTest extends StorageTestCase
{
    private const string JOB = 'command:app:import';

    public function testALockLeftByAWorkerThatWasReplacedIsTakenBackAndItsRunFails(): void
    {
        $held = $this->running('box-1:7:aaaa');
        $this->clock->sleep(30);
        $this->storage->registerWorker('box-1:7:bbbb', 'box-1', 7);

        $next = $this->storage->enqueue(self::JOB, 'default', Trigger::Schedule, $this->at('now'));

        self::assertTrue($this->locks()->acquire(self::JOB, $next, 3600));
        self::assertSame($next, $this->storage->lockOf(self::JOB)?->executionId);
        $lost = $this->storage->get($held);
        self::assertSame(ExecutionStatus::Failed, $lost?->status);
        self::assertSame(Note::make(Note::WORKER_LOST, 'box-1:7'), $lost->note);
    }

    public function testALockHeldByALiveWorkerStays(): void
    {
        $this->running('box-1:7:aaaa');
        $this->storage->registerWorker('box-2:7:cccc', 'box-2', 7);

        $next = $this->storage->enqueue(self::JOB, 'default', Trigger::Schedule, $this->at('now'));

        self::assertFalse($this->locks()->acquire(self::JOB, $next, 3600));
        self::assertSame(0, $this->locks()->sweep());
    }

    public function testAnExpiredLockIsTakenBackAndAFinishedRunsLockIsFreedQuietly(): void
    {
        $held = $this->running('box-1:7:aaaa', 60);
        $this->clock->sleep(61);

        self::assertSame(1, $this->locks()->sweep());
        self::assertSame(Note::LOCK_EXPIRED, $this->storage->get($held)?->note);

        $done = $this->running('box-1:7:aaaa');
        $this->storage->finish($done, new Outcome(true));

        self::assertSame(1, $this->locks()->sweep());
        self::assertSame(ExecutionStatus::Succeeded, $this->storage->get($done)?->status);
        self::assertNull($this->storage->lockOf(self::JOB));
    }

    public function testAnOperatorReleasesTheLock(): void
    {
        $held = $this->running('box-1:7:aaaa');

        self::assertTrue($this->locks()->releaseByOperator(self::JOB, 'ops@example.com'));
        self::assertFalse($this->locks()->releaseByOperator(self::JOB, 'ops@example.com'));
        self::assertSame(Note::make(Note::LOCK_RELEASED, 'ops@example.com'), $this->storage->get($held)?->note);
    }

    private function running(string $worker, int $ttl = 3600): string
    {
        [$host, $pid] = explode(':', $worker);
        $this->storage->registerWorker($worker, $host, (int) $pid);
        $id = $this->storage->enqueue(self::JOB, 'default', Trigger::Schedule, $this->at('now'));
        $this->storage->start($id, $host.':'.$pid);
        self::assertTrue($this->storage->tryLock(self::JOB, $id, $worker, $this->at(\sprintf('+%d seconds', $ttl))));

        return $id;
    }

    private function locks(): JobLocks
    {
        return new JobLocks($this->storage, $this->storage, $this->clock);
    }
}
