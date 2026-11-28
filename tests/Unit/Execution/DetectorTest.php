<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\Detector;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\Trigger;
use Headway\Job\PolicyResolver;
use Headway\Tests\Unit\StorageTestCase;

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

        self::assertSame(['missed' => 1, 'too_long' => 1, 'ended' => 0], $detector->detect());
        self::assertSame(ExecutionStatus::Missed, $this->storage->get($waiting)?->status);
        $flagged = $this->storage->get($long);
        self::assertSame(ExecutionStatus::TooLong, $flagged?->status);
        self::assertTrue($flagged->overran);
        self::assertSame(ExecutionStatus::Running, $this->storage->get($fresh)?->status);
    }
}
