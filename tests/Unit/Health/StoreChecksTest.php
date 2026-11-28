<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Health;

use Headway\Execution\Trigger;
use Headway\Health\HealthCheck;
use Headway\Health\HealthChecks;
use Headway\Health\StoreKind;
use Headway\Job\JobCatalog;
use Headway\Job\JobDescriber;
use Headway\Tests\Unit\StorageTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TraceableAdapter;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Lock\Store\InMemoryStore;

final class StoreChecksTest extends StorageTestCase
{
    public function testItTellsWhereTheStateAndTheLocksLive(): void
    {
        self::assertSame(StoreKind::Memory, StoreKind::ofCache(new ArrayAdapter()));
        self::assertSame(StoreKind::Local, StoreKind::ofCache(new TraceableAdapter(new FilesystemAdapter('headway-test', 0, sys_get_temp_dir()))));
        self::assertSame(StoreKind::Unknown, StoreKind::ofCache(null));
        self::assertSame(StoreKind::Memory, StoreKind::ofLocks(new LockFactory(new InMemoryStore())));
        self::assertSame(StoreKind::Local, StoreKind::ofLocks(new LockFactory(new FlockStore(sys_get_temp_dir()))));
    }

    public function testLocalStoresAreFineOnOneServerAndAWarningOnSeveral(): void
    {
        $checks = $this->checks(new FilesystemAdapter('headway-test', 0, sys_get_temp_dir()), new LockFactory(new FlockStore(sys_get_temp_dir())));
        self::assertSame(['state' => HealthCheck::INFO, 'lock' => HealthCheck::INFO], $checks);

        foreach (['web-1:4', 'web-2:7'] as $worker) {
            $this->storage->start($this->storage->enqueue('command:app:import', 'default', Trigger::Schedule, $this->at('14:00')), $worker);
        }
        $checks = $this->checks(new FilesystemAdapter('headway-test', 0, sys_get_temp_dir()), new LockFactory(new FlockStore(sys_get_temp_dir())));
        self::assertSame(['state' => HealthCheck::WARNING, 'lock' => HealthCheck::WARNING], $checks);
    }

    public function testAStateInMemoryIsCriticalAndNoLockAWarning(): void
    {
        self::assertSame(['state' => HealthCheck::CRITICAL, 'lock' => HealthCheck::WARNING], $this->checks(new ArrayAdapter(), null));
    }

    /**
     * @return array{state: string, lock: string}
     */
    private function checks(object $state, ?LockFactory $locks): array
    {
        $checks = new HealthChecks(new JobCatalog(new ServiceLocator([]), [], new JobDescriber()), $this->storage, $this->storage, $this->clock, 120, 90, 7, $state, $locks);
        $statuses = [];
        foreach ($checks->all() as $check) {
            $statuses[$check->id] = $check->status;
        }

        return ['state' => $statuses['state'], 'lock' => $statuses['lock']];
    }
}
