<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\Trigger;
use Headway\Job\JobCatalog;
use Headway\Runtime\RunJob;
use Headway\Runtime\RunJobHandler;
use Headway\Schedule\Planner;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A command the application marks #[AsSchedulableCommand] becomes a target with only the options it lists.
 */
final class SchedulableCommandsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $state = self::getContainer()->get('cache.app');
        \assert($state instanceof CacheItemPoolInterface);
        $state->clear();
        $this->storage()->setup();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        @unlink(sys_get_temp_dir().'/headway-tests/headway.sqlite');
    }

    public function testAMarkedCommandIsScheduledAndRunsWithItsOptions(): void
    {
        $targets = $this->cli('headway:targets');
        self::assertStringContainsString('app.command.app:reindex', $targets);
        self::assertStringContainsString('Reindex the search', $targets);
        self::assertStringContainsString('index*, full, since', $targets);

        $this->cli('headway:schedule', ['name' => 'reindex_products', 'target' => 'app.command.app:reindex', 'schedule' => '0 2 * * *', '--param' => ['index=products', 'full=1', 'since=2026-11-01']]);

        self::assertSame(ExecutionStatus::Succeeded, $this->runJob('screen:reindex_products')->status);
        self::assertSame('reindexed products (full) since 2026-11-01', $this->storage()->lastOf('screen:reindex_products')?->output);
    }

    public function testAnOptionOutsideItsChoicesFailsTheRun(): void
    {
        $this->cli('headway:schedule', ['name' => 'reindex_users', 'target' => 'app.command.app:reindex', 'schedule' => '0 2 * * *', '--param' => ['index=users']]);

        $execution = $this->runJob('screen:reindex_users');
        self::assertSame(ExecutionStatus::Failed, $execution->status);
        self::assertStringContainsString('takes one of products, orders', (string) $execution->errorMessage);
    }

    private function runJob(string $jobId): \Headway\Execution\Execution
    {
        $catalog = self::getContainer()->get(JobCatalog::class);
        $planner = self::getContainer()->get(Planner::class);
        $handler = self::getContainer()->get(RunJobHandler::class);
        \assert($catalog instanceof JobCatalog && $planner instanceof Planner && $handler instanceof RunJobHandler);

        $job = $catalog->find($jobId) ?? throw new \LogicException('No job '.$jobId);
        $run = $planner->send($job, new \DateTimeImmutable(), Trigger::Manual, 'tests')->envelope;
        \assert($run instanceof RunJob);
        $handler($run);

        return $this->storage()->get($run->executionId) ?? throw new \LogicException('No execution');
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
