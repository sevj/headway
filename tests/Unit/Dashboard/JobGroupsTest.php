<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Dashboard;

use Headway\Dashboard\JobGroups;
use Headway\Dashboard\SuiteLinks;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Job\Job;
use Headway\Job\JobSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

/**
 * @phpstan-import-type JobRow from \Headway\Dashboard\Board
 */
final class JobGroupsTest extends TestCase
{
    public function testTheJobsCreatedInHeadwayComeFirstThenTheCodeThenEachProductsMaintenance(): void
    {
        $groups = $this->jobGroups()->of([
            $this->row('task:tollbooth.inbound_prune', JobSource::Product),
            $this->row('command:app:import', JobSource::Code),
            $this->row('task:fluxx.prune_runs', JobSource::Product),
            $this->row('screen:shipments', JobSource::Screens),
            $this->row('command:headway:detect', JobSource::Product),
            $this->row('task:fluxx.self_heal', JobSource::Product),
        ]);

        self::assertSame(
            [['screens', null], ['code', null], ['product', 'fluxx'], ['product', 'headway'], ['product', 'tollbooth']],
            array_map(static fn (array $group): array => [$group['source'], $group['product']['id'] ?? null], $groups),
        );
        self::assertCount(2, $groups[2]['rows'], 'Fluxx\'s two maintenance tasks are one group.');
    }

    public function testMaintenanceIsFoldedUnlessOneOfItsJobsNeedsSomeone(): void
    {
        $groups = $this->jobGroups()->of([
            $this->row('screen:shipments', JobSource::Screens),
            $this->row('task:fluxx.prune_runs', JobSource::Product),
            $this->row('task:tollbooth.inbound_prune', JobSource::Product, attention: 2),
        ]);

        self::assertSame([true, false, true], array_map(static fn (array $group): bool => $group['open'], $groups));
        self::assertSame(2, $groups[2]['attention']);
    }

    private function jobGroups(): JobGroups
    {
        return new JobGroups(new SuiteLinks([], [], $this->createStub(TargetJobStoreInterface::class), $this->createStub(UrlGeneratorInterface::class)));
    }

    /**
     * @return JobRow
     */
    private function row(string $id, JobSource $source, int $attention = 0): array
    {
        return [
            'job' => new Job($id, 'default', $source, $id, CronExpressionTrigger::fromSpec('0 * * * *')),
            'launches' => $id,
            'words' => ['key' => 'words.hourly', 'params' => [], 'expression' => '0 * * * *'],
            'next' => null,
            'left' => null,
            'last' => null,
            'strip' => [],
            'paused' => false,
            'pausedBy' => null,
            'attention' => $attention,
            'finished' => null,
            'failedInARow' => 0,
        ];
    }
}
