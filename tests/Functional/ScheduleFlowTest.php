<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\ExecutionStatus;
use Headway\Job\JobCatalog;
use Headway\Runtime\RunJob;
use Headway\Runtime\RunJobHandler;
use Headway\Tests\Fixtures\App\Cleanup;
use Headway\Tests\Fixtures\App\ImportCommand;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Messenger\Transport\TransportInterface;

final class ScheduleFlowTest extends KernelTestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 05:59:30', 'UTC');
        Clock::set($this->clock);
        ImportCommand::$fail = false;
        Cleanup::$purged = 0;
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

    public function testHeadwayListsTheHostTasksAndItsOwn(): void
    {
        $catalog = self::getContainer()->get(JobCatalog::class);
        \assert($catalog instanceof JobCatalog);

        $ids = array_map(static fn ($job): string => $job->id, $catalog->jobs());
        sort($ids);
        self::assertSame([
            'command:app:import --source=erp',
            'command:headway:detect',
            'command:headway:prune',
            'service:'.Cleanup::class.'::purge',
            'task:fake.prune',
        ], $ids);
    }

    public function testTheSchedulerWorkerSendsRunsAndTheJobWorkerRecordsThem(): void
    {
        $scheduler = $this->transport('messenger.transport.scheduler_default');
        $first = $this->scheduled($scheduler);
        self::assertSame([], $first, 'the first tick starts the checkpoint');

        $this->clock->sleep(61);
        $byJob = [];
        foreach ($this->scheduled($scheduler) as [$run, $transports]) {
            $byJob[$run->jobId] = [$run, $transports];
        }
        self::assertSame(['headway_jobs'], $byJob['command:app:import --source=erp'][1]);
        self::assertSame(['cleanup'], $byJob['service:'.Cleanup::class.'::purge'][1]);

        foreach ($byJob as [$run]) {
            $this->handler()($run);
        }

        $import = $this->storage()->lastOf('command:app:import --source=erp');
        self::assertSame(ExecutionStatus::Succeeded, $import?->status);
        self::assertSame(0, $import->exitCode);
        self::assertSame("connecting to erp\nimported 42 prices", $import->output);

        $purge = $this->storage()->lastOf('service:'.Cleanup::class.'::purge');
        self::assertSame(ExecutionStatus::Succeeded, $purge?->status);
        self::assertSame('purged 3 carts', $purge->output);
        self::assertSame(1, Cleanup::$purged);
    }

    public function testHeadwaysOwnTasksRunInTheSchedulerWorkerSinceTheyWatchTheJobTransport(): void
    {
        $scheduler = $this->transport('messenger.transport.scheduler_headway');
        $this->scheduled($scheduler);
        $this->clock->sleep(31);

        self::assertSame([], $this->scheduled($scheduler), 'nothing is sent to the job transport');
        $detect = $this->storage()->lastOf('command:headway:detect');
        self::assertSame(ExecutionStatus::Succeeded, $detect?->status);
        self::assertSame('0 missed, 0 too long, 0 followed to their end, 0 locks taken back.', $detect->output);
    }

    public function testAFailingCommandKeepsItsOutputAndExitCode(): void
    {
        ImportCommand::$fail = true;
        $this->runCli('headway:run', ['job' => 'command:app:import --source=erp']);

        $queued = [];
        $jobs = $this->transport('messenger.transport.headway_jobs');
        foreach ($jobs->get() as $envelope) {
            $queued[] = $envelope->getMessage();
            $jobs->ack($envelope);
        }
        self::assertCount(1, $queued);
        self::assertInstanceOf(RunJob::class, $queued[0]);
        $this->handler()($queued[0]);

        $run = $this->storage()->lastOf('command:app:import --source=erp');
        self::assertSame(ExecutionStatus::Failed, $run?->status);
        self::assertSame('manual', $run->trigger->value);
        self::assertSame(1, $run->exitCode);
        self::assertSame("connecting to erp\nthe ERP did not answer", $run->output);
        self::assertStringContainsString('exited with code "1"', (string) $run->errorMessage);
    }

    public function testAPausedJobIsNotSent(): void
    {
        $this->runCli('headway:pause', ['job' => 'command:app:import --source=erp']);
        $scheduler = $this->transport('messenger.transport.scheduler_default');
        $this->scheduled($scheduler);
        $this->clock->sleep(31);

        $jobs = array_map(static fn (array $sent): string => $sent[0]->jobId, $this->scheduled($scheduler));
        self::assertNotContains('command:app:import --source=erp', $jobs);
        self::assertContains('service:'.Cleanup::class.'::purge', $jobs);
    }

    public function testListAndHealthCommands(): void
    {
        $list = $this->runCli('headway:list');
        self::assertStringContainsString('command:app:import --source=erp', $list);
        self::assertStringContainsString('every 60 seconds', $list);

        $health = $this->runCli('headway:health', [], 1);
        self::assertStringContainsString('No scheduler worker reads', $health);
    }

    /**
     * The runs a scheduler transport hands out, with the transports they go to. Symfony 7.4 yields a
     * RedispatchMessage; 8.2 unwraps it into a TransportNamesStamp.
     *
     * @return list<array{RunJob, list<string>}>
     */
    private function scheduled(TransportInterface $transport): array
    {
        $runs = [];
        foreach ($transport->get() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof RedispatchMessage) {
                $transports = (array) $message->transportNames;
                $message = $message->envelope instanceof Envelope ? $message->envelope->getMessage() : $message->envelope;
            } else {
                $transports = $envelope->last(TransportNamesStamp::class)?->getTransportNames() ?? [];
            }
            self::assertInstanceOf(RunJob::class, $message);
            $runs[] = [$message, array_values(array_filter($transports, \is_string(...)))];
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

    private function handler(): RunJobHandler
    {
        $handler = self::getContainer()->get(RunJobHandler::class);
        \assert($handler instanceof RunJobHandler);

        return $handler;
    }

    /**
     * @param array<string, string> $input
     */
    private function runCli(string $command, array $input = [], int $expected = 0): string
    {
        $application = new Application(self::$kernel ?? throw new \LogicException('No kernel.'));
        $tester = new CommandTester($application->find($command));
        $status = $tester->execute($input);
        self::assertSame($expected, $status, $tester->getDisplay());

        return $tester->getDisplay();
    }
}
