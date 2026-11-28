<?php

declare(strict_types=1);

namespace Headway\Tests\Fixtures\App;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Schedule\RecurringTask;
use Switchyard\Contracts\Schedule\RecurringTaskProviderInterface;
use Switchyard\Contracts\Schedule\SchedulableTarget;
use Switchyard\Contracts\Schedule\SchedulableTargetProviderInterface;
use Switchyard\Contracts\Schedule\TargetParameter;
use Switchyard\Contracts\Schedule\TargetStatus;

/**
 * A product shaped like Fluxx: a maintenance task, and workflows to start whose runs end later.
 */
final class FakeProduct implements RecurringTaskProviderInterface, SchedulableTargetProviderInterface
{
    /**
     * @var list<array{string, array<string, string|int|bool|null>, string}>
     */
    public static array $started = [];

    /**
     * @var array<string, TargetStatus>
     */
    public static array $runs = [];

    public function recurringTasks(): array
    {
        return [
            new RecurringTask('fake.prune', 'Prune', 'app:import --source=prune', '0 3 * * *'),
            new RecurringTask('fake.push', 'Push', 'app:import --source=push', '5 minutes', false),
        ];
    }

    public function targets(): array
    {
        return [new SchedulableTarget('fake.workflow.sync', 'Sync', [new TargetParameter('channel', 'Channel')])];
    }

    public function start(string $targetId, array $parameters, ObjectReference $cause): ObjectReference
    {
        $id = 'run-'.(\count(self::$started) + 1);
        self::$started[] = [$targetId, $parameters, (string) $cause];
        self::$runs[$id] = TargetStatus::Running;

        return new ObjectReference('fake', 'run', $id);
    }

    public function status(ObjectReference $started): ?TargetStatus
    {
        return 'fake' === $started->product ? (self::$runs[$started->id] ?? null) : null;
    }
}
