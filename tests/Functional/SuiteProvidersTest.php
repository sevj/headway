<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Dashboard\Access;
use Headway\Dashboard\Board;
use Headway\Dashboard\Suite\HeadwayActivity;
use Headway\Dashboard\Suite\HeadwayHealth;
use Headway\Dashboard\Suite\HeadwayHealthDetails;
use Headway\Dashboard\Suite\HeadwaySearch;
use Headway\Dashboard\Suite\HeadwaySummary;
use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Health\HealthChecks;
use Headway\Job\JobCatalog;
use Psr\Cache\CacheItemPoolInterface;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Search\SearchQuery;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What Headway gives the suite pages: its health, its card, its activity and its search results.
 */
final class SuiteProvidersTest extends KernelTestCase
{
    private DoctrineStorage $storage;

    protected function setUp(): void
    {
        Clock::set(new MockClock('2026-11-28 14:06:00', 'UTC'));
        self::bootKernel();
        $state = self::getContainer()->get('cache.app');
        \assert($state instanceof CacheItemPoolInterface);
        $state->clear();
        $this->storage = $this->service(DoctrineStorage::class);
        $this->storage->setup();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Clock::set(new NativeClock());
        @unlink(sys_get_temp_dir().'/headway-tests/headway.sqlite');
    }

    public function testTheSuiteSeesHeadwaysHealthCardActivityAndJobs(): void
    {
        if (!interface_exists(\Switchyard\Kit\Health\HealthCheckProviderInterface::class)) {
            self::markTestSkipped('The suite pages come with switchyard-kit 0.3.');
        }
        $failed = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Manual, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')), 'ops@demo.test');
        $this->storage->start($failed, 'web-1:1');
        $this->storage->finish($failed, Outcome::failure(new \RuntimeException('the ERP did not answer')));

        $translator = $this->service(TranslatorInterface::class);
        $router = $this->service(UrlGeneratorInterface::class);
        $board = $this->service(Board::class);

        $checks = iterator_to_array((new HeadwayHealth($this->service(HealthChecks::class), $translator, $router))->checks(), false);
        $worker = array_values(array_filter($checks, static fn ($check): bool => 'headway.scheduler_worker' === $check->id))[0];
        self::assertSame(HealthStatus::Critical, $worker->status);
        self::assertSame('scheduler worker', $worker->label);
        self::assertNull($worker->url, 'the worker has no screen of its own');
        $failed = array_values(array_filter($checks, static fn ($check): bool => 'headway.failed' === $check->id))[0];
        self::assertSame('/switchyard/headway/executions?status=failed', $failed->url);

        $details = new HeadwayHealthDetails($board, $translator);
        self::assertSame('headway', $details->product());
        self::assertCount(1, $details->headline());
        self::assertSame(['jobs', 'paused'], array_map(static fn ($fact): string => $fact->label, $details->facts()));
        self::assertSame([], $details->probes(), 'Headway has no HTTP probe');

        $summary = (new HeadwaySummary($board, $translator, $router))->summary();
        self::assertSame(["Runs 24\u{a0}h", "Failed 24\u{a0}h", "Missed 24\u{a0}h"], array_map(static fn ($figure): string => $figure->label, $summary->figures));
        foreach ($summary->lines as $line) {
            self::assertStringNotContainsString('headway:', $line->text, 'Headway\'s own tasks and the products\' tasks are left out of the next runs');
        }
        self::assertSame(['1', '1', '0'], array_map(static fn ($figure): string => $figure->value, $summary->figures));
        self::assertSame(Tone::Bad, $summary->figures[1]->tone);
        self::assertNotEmpty($summary->lines);
        self::assertNotNull($summary->lines[0]->at);

        $activity = iterator_to_array((new HeadwayActivity($board, $this->service(JobCatalog::class), $translator, $router))->recent(5), false);
        self::assertSame('app:import --source=erp failed', $activity[0]->text);
        self::assertSame('ops@demo.test', $activity[0]->actor);
        self::assertSame(Tone::Bad, $activity[0]->tone);

        $results = iterator_to_array((new HeadwaySearch($board, new Access(), $translator, $router))->search(SearchQuery::within('import', 5, 500)), false);
        self::assertCount(1, $results);
        self::assertSame('app:import --source=erp', $results[0]->label);
        self::assertSame('every minute', $results[0]->secondary);
        self::assertSame(Tone::Bad, $results[0]->tone);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        \assert($service instanceof $id);

        return $service;
    }
}
