<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\Detector;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\Trigger;
use Headway\Job\PolicyResolver;
use Headway\Job\TargetRegistry;
use Headway\Tests\Fixtures\App\FakeProduct;
use Headway\Tests\Unit\StorageTestCase;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Schedule\TargetStatus;

final class DetectorTest extends StorageTestCase
{
    public function testARunNoWorkerPickedUpIsMissedAndALongRunIsFlagged(): void
    {
        $waiting = $this->storage->enqueue('command:app:export', 'default', Trigger::Schedule, $this->at('14:00'));
        $fresh = $this->storage->enqueue('command:app:mail', 'default', Trigger::Schedule, $this->at('14:00'));
        $long = $this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('14:00'));
        $this->storage->start($long, 'web-1:1');
        $this->clock->sleep(121);
        $this->storage->enqueue('command:app:mail', 'default', Trigger::Schedule, $this->at('14:02'));
        $this->storage->start($fresh, 'web-1:2');

        $detector = new Detector($this->storage, new PolicyResolver(jobs: ['command:app:import' => ['max_duration' => 60]]), $this->clock);

        self::assertSame(['missed' => 1, 'too_long' => 1, 'ended' => 0, 'lost' => 0], $detector->detect());
        self::assertSame(ExecutionStatus::Missed, $this->storage->get($waiting)?->status);
        $flagged = $this->storage->get($long);
        self::assertSame(ExecutionStatus::TooLong, $flagged?->status);
        self::assertTrue($flagged->overran);
        self::assertSame(ExecutionStatus::Running, $this->storage->get($fresh)?->status);
    }

    public function testARunEndsAsSoonAsItsTargetSaysItFinished(): void
    {
        FakeProduct::$runs = ['run-1' => TargetStatus::Failed, 'run-2' => TargetStatus::Running];
        $ended = $this->storage->enqueue('target:sync', 'default', Trigger::Schedule, $this->at('14:00'));
        $this->storage->start($ended, 'web-1:1');
        $this->storage->attachStarted($ended, 'fake:run:run-1');
        $other = $this->storage->enqueue('target:sync', 'default', Trigger::Schedule, $this->at('14:00'));
        $this->storage->start($other, 'web-1:2');
        $this->storage->attachStarted($other, 'fake:run:run-2');

        $detector = new Detector($this->storage, new PolicyResolver(), $this->clock, targets: new TargetRegistry([new FakeProduct()]));

        self::assertSame(1, $detector->targetFinished(new ObjectReference('fake', 'run', 'run-1')));
        self::assertSame(ExecutionStatus::Failed, $this->storage->get($ended)?->status);
        self::assertSame(ExecutionStatus::Running, $this->storage->get($other)?->status);
    }
}
