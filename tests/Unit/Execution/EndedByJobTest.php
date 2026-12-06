<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\EndedByJob;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Tests\Unit\StorageTestCase;

/**
 * What went through each job's link: the storage counts it in one query, as the executions themselves would.
 */
final class EndedByJobTest extends StorageTestCase
{
    public function testTheStorageCountsWhatTheExecutionsSay(): void
    {
        $ran = function (string $job, string $at, ?Outcome $outcome): void {
            $id = $this->storage->enqueue($job, '* * * * *', Trigger::Schedule, $this->at($at));
            if (null !== $outcome) {
                $this->storage->start($id, 'worker:1');
                $this->clock->modify('+1 second');
                $this->storage->finish($id, $outcome);
            }
        };
        $ran('app.shipments', '-50 minutes', new Outcome(true));
        $ran('app.shipments', '-20 minutes', Outcome::failure(new \RuntimeException('Carrier down.')));
        $ran('app.shipments', '-10 minutes', new Outcome(true));
        $ran('app.prices', '-5 minutes', new Outcome(true));
        $ran('app.prices', '-1 minute', null);
        $ran('app.stock', '-2 hours', new Outcome(true));
        $missed = $this->storage->enqueue('app.stock', '* * * * *', Trigger::Schedule, $this->at('-30 minutes'));
        $this->storage->markMissed($missed, 'No worker.');

        $from = $this->at('-1 hour');
        $to = $this->at('+1 minute');
        $counted = $this->storage->endedByJob($from, $to);
        ksort($counted);

        self::assertSame(['app.prices', 'app.shipments', 'app.stock'], array_keys($counted));
        self::assertSame([3, 1], [$counted['app.shipments']['count'], $counted['app.shipments']['failed']]);
        self::assertSame([1, 0, null], [$counted['app.prices']['count'], $counted['app.prices']['failed'], $counted['app.prices']['lastFailed']], 'a scheduled one has not ended');
        self::assertSame([1, 1], [$counted['app.stock']['count'], $counted['app.stock']['failed']], 'a missed one counts as failed, the one of two hours ago is out');

        $fromExecutions = EndedByJob::count($this->storage->between($from, $to));
        ksort($fromExecutions);
        self::assertEquals($fromExecutions, $counted);
    }
}
