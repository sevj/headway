<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Dashboard\Suite\HeadwayLinks;
use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\Outcome;
use Headway\Execution\TargetJob;
use Headway\Execution\Trigger;
use Headway\Tests\Fixtures\App\ReindexCommand;
use Psr\Cache\CacheItemPoolInterface;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Reference\ObjectReference;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Headway's links: each job schedules its target, a #[Link] on a command starts from the jobs that run it,
 * and a run recorded as a cause counts for its job.
 */
final class SuiteLinksTest extends KernelTestCase
{
    private DoctrineStorage $storage;

    protected function setUp(): void
    {
        self::bootKernel();
        $state = self::getContainer()->get('cache.app');
        \assert($state instanceof CacheItemPoolInterface);
        $state->clear();
        $storage = self::getContainer()->get(DoctrineStorage::class);
        \assert($storage instanceof DoctrineStorage);
        $this->storage = $storage;
        $this->storage->setup();
        $this->storage->saveTargetJob(new TargetJob('orders', 'fluxx.workflow.orders_import', '10 minutes'));
        $this->storage->saveTargetJob(new TargetJob('nightly_reindex', 'app.command.app:reindex', '1 day'));
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        @unlink(sys_get_temp_dir().'/headway-tests/headway.sqlite');
    }

    public function testEachJobSchedulesItsTarget(): void
    {
        $keys = array_map(static fn (Link $link): string => $link->key(), iterator_to_array($this->links()->links(), false));

        self::assertContains('headway:job:screen:orders|schedules|fluxx:workflow:orders_import', $keys);
        self::assertContains('headway:job:task:fake.prune|schedules|product:fake', $keys);
        self::assertSame([], array_filter($keys, static fn (string $key): bool => str_contains($key, 'nightly_reindex')), 'a job on a command has no target of its own');
    }

    public function testALinkOnACommandStartsFromTheJobsThatRunIt(): void
    {
        self::assertSame(['headway:job:screen:nightly_reindex'], array_map('strval', iterator_to_array($this->links()->origins(ReindexCommand::class), false)));
        self::assertSame([], iterator_to_array($this->links()->origins(self::class), false));
    }

    public function testARunCountsForItsJob(): void
    {
        $id = $this->storage->enqueue('screen:orders', 'default', Trigger::Schedule, new \DateTimeImmutable('-2 minutes'));
        $this->storage->start($id, 'worker-1:1');
        $this->storage->finish($id, Outcome::failure(new \RuntimeException('Fluxx refused the run')));

        self::assertSame('headway:job:screen:orders', (string) $this->links()->origin(new ObjectReference('headway', 'execution', $id)));
        self::assertNull($this->links()->origin(new ObjectReference('fluxx', 'run', $id)));

        $activity = iterator_to_array($this->links()->activity(new \DateTimeImmutable('-1 hour')), false);
        self::assertCount(1, $activity);
        self::assertSame('headway:job:screen:orders|schedules|fluxx:workflow:orders_import', $activity[0]->link->key());
        self::assertSame([1, 1, true], [$activity[0]->count, $activity[0]->failed, $activity[0]->lastFailed()]);
    }

    private function links(): HeadwayLinks
    {
        $links = self::getContainer()->get(HeadwayLinks::class);
        \assert($links instanceof HeadwayLinks);

        return $links;
    }
}
