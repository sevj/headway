<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\ByHour;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Tests\Unit\StorageTestCase;

/**
 * The home page's pulse counts the day's runs by hour: the storage groups them in its query, as the fallback would
 * from the rows.
 */
final class ByHourTest extends StorageTestCase
{
    public function testTheStorageCountsWhatTheFallbackWould(): void
    {
        $ran = function (string $at, ?Outcome $outcome): void {
            $id = $this->storage->enqueue('app.prices', '* * * * *', Trigger::Schedule, $this->at($at));
            if (null !== $outcome) {
                $this->storage->start($id, 'worker:1');
                $this->storage->finish($id, $outcome);
            }
        };
        $ran('-130 minutes', new Outcome(true));
        $ran('-70 minutes', new Outcome(true));
        $ran('-68 minutes', Outcome::failure(new \RuntimeException('Feed down.')));
        $ran('-5 minutes', new Outcome(true));
        $ran('-1 minute', null);
        $this->storage->recordMissed('app.report', 'default', $this->at('-3 minutes'), null, 'worker_down');

        $from = $this->at('-1 day');
        $to = $this->at('+1 hour');
        $counted = $this->storage->countByHour($from, $to);
        ksort($counted);

        self::assertSame(['2026-11-28 11' => [1, 0], '2026-11-28 12' => [2, 1], '2026-11-28 14' => [2, 0]], $counted, 'a queued run is not counted yet, a missed one is');
        $fallback = ByHour::count($this->storage->between($from, $to));
        ksort($fallback);
        self::assertSame($counted, $fallback);
    }
}
