<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Headway\Execution\DrawnBetween;
use Headway\Execution\Execution;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Tests\Unit\StorageTestCase;

/**
 * A day's timeline draws a frequent job as a band from its first run, with its failures on it: the storage leaves
 * the other successes out in its query, as the filter would.
 */
final class DrawnBetweenTest extends StorageTestCase
{
    public function testTheStorageLeavesOutWhatTheFilterWould(): void
    {
        $ran = function (string $job, string $at, ?Outcome $outcome): string {
            $id = $this->storage->enqueue($job, '* * * * *', Trigger::Schedule, $this->at($at));
            if (null !== $outcome) {
                $this->storage->start($id, 'worker:1');
                $this->clock->modify('+1 second');
                $this->storage->finish($id, $outcome);
            }

            return $id;
        };
        $first = $ran('app.prices', '-50 minutes', new Outcome(true));
        $ran('app.prices', '-40 minutes', new Outcome(true));
        $failed = $ran('app.prices', '-30 minutes', Outcome::failure(new \RuntimeException('Feed down.')));
        $ran('app.prices', '-20 minutes', new Outcome(true));
        $pending = $ran('app.prices', '-1 minute', null);
        $daily = $ran('app.report', '-45 minutes', new Outcome(true));
        $dailyAgain = $ran('app.report', '-15 minutes', new Outcome(true));

        $from = $this->at('-1 hour');
        $to = $this->at('+1 minute');
        $drawn = self::ids($this->storage->drawnBetween($from, $to, ['app.prices']));
        self::assertSame([$first, $daily, $failed, $dailyAgain, $pending], $drawn, 'The quiet job keeps its first run and what did not succeed; the other keeps everything.');
        self::assertSame($drawn, self::ids(DrawnBetween::filter($this->storage->between($from, $to), ['app.prices'])));
        self::assertSame(self::ids($this->storage->between($from, $to)), self::ids($this->storage->drawnBetween($from, $to, [])), 'No quiet job: every execution.');
    }

    /**
     * @param list<Execution> $executions
     *
     * @return list<string>
     */
    private static function ids(array $executions): array
    {
        return array_map(static fn (Execution $execution): string => $execution->id, $executions);
    }
}
