<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\ExecutionStatus;
use Headway\Job\JobCatalog;
use Headway\Runtime\RunJob;
use Headway\Runtime\RunJobHandler;
use Headway\Tests\Fixtures\App\FakeProduct;
use Psr\Cache\CacheItemPoolInterface;
use Switchyard\Contracts\Schedule\TargetStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\Transport\TransportInterface;

final class ProductsFlowTest extends KernelTestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 05:59:30', 'UTC');
        Clock::set($this->clock);
        FakeProduct::$started = [];
        FakeProduct::$runs = [];
        self::bootKernel();
        $state = self::getContainer()->get('cache.app');
        \assert($state instanceof CacheItemPoolInterface);
        $state->clear();
        $this->storage()->setup();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Clock::set(new NativeClock());
        @unlink(sys_get_temp_dir().'/headway-tests/headway.sqlite');
    }

    public function testTheProductsMaintenanceTasksAreJobsWhenEnabled(): void
    {
        $catalog = self::getContainer()->get(JobCatalog::class);
        \assert($catalog instanceof JobCatalog);
        $ids = array_map(static fn ($job): string => $job->id, $catalog->jobs());

        self::assertContains('task:fake.prune', $ids);
        self::assertNotContains('task:fake.push', $ids, 'a task off by default stays off');
        self::assertSame('Prune', $catalog->find('task:fake.prune')?->label);
    }

    public function testAJobOnATargetStartsItAndLastsUntilWhatItStartedEnds(): void
    {
        $this->cli('headway:targets');
        $this->cli('headway:schedule', ['name' => 'sync_2min', 'target' => 'fake.workflow.sync', 'schedule' => '2 minutes', '--param' => ['channel=shopify']]);

        $scheduler = $this->transport('messenger.transport.scheduler_headway');
        $this->runs($scheduler);
        $this->clock->sleep(121);
        $runs = array_values(array_filter($this->runs($scheduler), static fn (RunJob $run): bool => 'screen:sync_2min' === $run->jobId));
        self::assertCount(1, $runs);

        $handler = self::getContainer()->get(RunJobHandler::class);
        \assert($handler instanceof RunJobHandler);
        $handler($runs[0]);

        self::assertSame([['fake.workflow.sync', ['channel' => 'shopify'], 'headway:execution:'.$runs[0]->executionId]], FakeProduct::$started);
        $execution = $this->storage()->get($runs[0]->executionId);
        self::assertSame(ExecutionStatus::Running, $execution?->status);
        self::assertSame('fake:run:run-1', $execution->startedRef);

        $this->cli('headway:detect');
        self::assertSame(ExecutionStatus::Running, $this->storage()->get($runs[0]->executionId)?->status, 'still running while the run is');

        FakeProduct::$runs['run-1'] = TargetStatus::Failed;
        $this->cli('headway:detect');
        $ended = $this->storage()->get($runs[0]->executionId);
        self::assertSame(ExecutionStatus::Failed, $ended->status);
        self::assertSame('fake:run:run-1 failed.', $ended->errorMessage);
    }

    /**
     * @return list<RunJob>
     */
    private function runs(TransportInterface $transport): array
    {
        $runs = [];
        foreach ($transport->get() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof RedispatchMessage) {
                $message = $message->envelope instanceof Envelope ? $message->envelope->getMessage() : $message->envelope;
            }
            if ($message instanceof RunJob) {
                $runs[] = $message;
            }
        }

        return $runs;
    }

    private function transport(string $id): TransportInterface
    {
        $transport = self::getContainer()->get($id);
        \assert($transport instanceof TransportInterface);

        return $transport;
    }

    private function storage(): DoctrineStorage
    {
        $storage = self::getContainer()->get(DoctrineStorage::class);
        \assert($storage instanceof DoctrineStorage);

        return $storage;
    }

    /**
     * @param array<string, string|list<string>> $input
     */
    private function cli(string $command, array $input = []): string
    {
        $tester = new CommandTester((new Application(self::$kernel ?? throw new \LogicException('No kernel.')))->find($command));
        self::assertSame(0, $tester->execute($input), $tester->getDisplay());

        return $tester->getDisplay();
    }
}
