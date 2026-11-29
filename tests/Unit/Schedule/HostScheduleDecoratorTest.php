<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Schedule;

use Headway\Job\JobDescriber;
use Headway\Job\Policies;
use Headway\Job\PolicyResolver;
use Headway\Schedule\HostScheduleDecorator;
use Headway\Schedule\Planner;
use Headway\Tests\Unit\StorageTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\Trigger\JitterTrigger;

final class HostScheduleDecoratorTest extends StorageTestCase
{
    public function testJobsRunOnlyInTheirEnvironmentsAndWithTheirJitter(): void
    {
        $host = (new Schedule())->add(
            RecurringMessage::cron('0 6 * * *', new RunCommandMessage('app:import')),
            RecurringMessage::cron('0 7 * * *', new RunCommandMessage('app:report')),
            RecurringMessage::cron('0 8 * * *', new RunCommandMessage('app:mail')),
        );
        $policies = new PolicyResolver(new Policies(), [
            'command:app:import' => ['environments' => ['prod']],
            'command:app:report' => ['jitter' => 30],
        ]);
        $decorator = new HostScheduleDecorator($host, 'default', new Planner($this->storage, $this->storage, $policies, $this->clock), new JobDescriber(), new ArrayAdapter(), null, $policies, 'staging');

        $messages = $decorator->getSchedule()->getRecurringMessages();

        self::assertCount(2, $messages, 'app:import runs in prod only');
        $triggers = array_map(static fn (RecurringMessage $message): string => $message->getTrigger()::class, $messages);
        self::assertContains(JitterTrigger::class, $triggers, 'app:report is spread by up to 30 s');
    }

    public function testTheScheduleLockOutlivesACrashedWorkerByTheMarginOnly(): void
    {
        $host = (new Schedule())->add(RecurringMessage::every('1 minute', new RunCommandMessage('app:import')));
        $store = new class implements PersistingStoreInterface {
            public ?float $ttl = null;
            private bool $held = false;

            public function save(Key $key): void
            {
                $this->held = true;
            }

            public function delete(Key $key): void
            {
                $this->held = false;
            }

            public function exists(Key $key): bool
            {
                return $this->held;
            }

            public function putOffExpiration(Key $key, float $ttl): void
            {
                $this->ttl = $ttl;
            }
        };
        $decorator = new HostScheduleDecorator($host, 'default', new Planner($this->storage, $this->storage, new PolicyResolver(), $this->clock), new JobDescriber(), new ArrayAdapter(), new LockFactory($store));

        $lock = $decorator->getSchedule()->getLock();
        self::assertNotNull($lock);
        self::assertTrue($lock->acquire());

        self::assertSame(HostScheduleDecorator::LOCK_TTL, $store->ttl, 'Symfony\'s 300 s default kept the successor waiting for minutes');
    }

    public function testTheApplicationPinsAJobId(): void
    {
        $describer = new JobDescriber('headway', ['command:app:import --source=erp --since=yesterday' => 'nightly_import']);

        self::assertSame('nightly_import', $describer->describe('default', RecurringMessage::cron('0 6 * * *', new RunCommandMessage('app:import --source=erp --since=yesterday')))->id);
        self::assertSame('command:app:mail', $describer->describe('default', RecurringMessage::cron('0 6 * * *', new RunCommandMessage('app:mail')))->id);
    }
}
