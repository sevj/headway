<?php

declare(strict_types=1);

namespace Headway\Tests\Functional;

use Headway\Dashboard\Board;
use Headway\Dashboard\Mcp\ListExecutionsTool;
use Headway\Dashboard\Mcp\ListJobsTool;
use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\Outcome;
use Headway\Execution\TargetJob;
use Headway\Execution\Trigger;
use Headway\Job\Policies;
use Psr\Cache\CacheItemPoolInterface;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class DashboardTest extends WebTestCase
{
    private KernelBrowser $browser;
    private DoctrineStorage $storage;

    protected function setUp(): void
    {
        Clock::set(new MockClock('2026-11-28 14:06:00', 'UTC'));
        $this->browser = self::createClient();
        $state = self::getContainer()->get('cache.app');
        \assert($state instanceof CacheItemPoolInterface);
        $state->clear();
        $storage = self::getContainer()->get(DoctrineStorage::class);
        \assert($storage instanceof DoctrineStorage);
        $this->storage = $storage;
        $this->storage->setup();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Clock::set(new NativeClock());
        @unlink(sys_get_temp_dir().'/headway-tests/headway.sqlite');
    }

    public function testEveryScreenRendersWithItsData(): void
    {
        $failed = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')));
        $this->storage->start($failed, 'web-1:42');
        $this->storage->finish($failed, new Outcome(false, 1, "connecting to erp\nthe ERP did not answer", 'App\Erp\TimeoutException', 'The ERP did not answer within 240 s'));
        $this->storage->recordMissed('command:headway:detect', 'headway', new \DateTimeImmutable('2026-11-28 13:00', new \DateTimeZone('UTC')), null, 'worker_down');
        $this->storage->saveTargetJob(new TargetJob('sync_2min', 'fake.workflow.sync', '2 minutes', ['channel' => 'shopify'], new Policies(), null, 'admin@demo.test'));

        $jobs = $this->page('/switchyard/headway/jobs');
        self::assertMatchesRegularExpression('#<link rel="icon" type="image/svg\+xml" href="[^"]*/headway/favicon\.svg\?v=#', $jobs);
        self::assertStringContainsString('app:import --source=erp', $jobs);
        self::assertStringContainsString('sync_2min', $jobs);
        self::assertStringContainsString('every minute', $jobs, 'an interval in words');
        self::assertStringNotContainsString('every 60 seconds', $jobs, 'the words say it all');
        self::assertStringContainsString('every day at 03:00', $jobs, 'a product task\'s cron in words');
        self::assertStringContainsString('class="sy-strip"', $jobs);
        self::assertMatchesRegularExpression('/sy-tr bad.*app:import --source=erp/s', $jobs, 'a failing job comes first, tinted');

        $job = $this->page('/switchyard/headway/jobs/command:app:import --source=erp');
        self::assertStringContainsString('The ERP did not answer within 240 s', $job);
        self::assertStringContainsString('Run now', $job);
        self::assertStringContainsString('Next 10 runs', $job);

        $target = $this->page('/switchyard/headway/jobs/screen:sync_2min');
        self::assertStringContainsString('fake.workflow.sync', $target);
        self::assertStringContainsString('channel = shopify', $target);

        $executions = $this->page('/switchyard/headway/executions');
        self::assertStringContainsString('FAILED', $executions);
        $execution = $this->page('/switchyard/headway/executions/'.$failed);
        self::assertStringContainsString('the ERP did not answer', $execution);
        self::assertStringContainsString('App\Erp\TimeoutException', $execution);

        $today = $this->page('/switchyard/headway/today');
        self::assertStringContainsString('class="hw-timeline"', $today);
        self::assertStringContainsString('hw-run bad', $today);

        $home = $this->page('/switchyard/headway/');
        self::assertStringContainsString('<div data-refresh-region="home-verdict">', $home, 'the home page is live');
        self::assertSame(3, substr_count($home, 'data-refresh-region="home-'), 'the live indicator stays out of what it refreshes');
        self::assertStringContainsString('<h1 class="bad">Two failures.</h1>', $home, 'the failed job and the critical check');
        self::assertMatchesRegularExpression('#<a class="sy-feed-row" href="/switchyard/headway/executions/'.preg_quote($failed, '#').'"><span class="sy-dot bad" aria-hidden="true"></span><span><b>app:import --source=erp</b><span class="what" title="The ERP did not answer within 240 s">The ERP did not answer within 240 s</span></span><time datetime="[^"]+">[0-9/ ]*14:06</time></a>#', $home, 'a failing job links to its failed execution');
        self::assertStringContainsString('<b>Scheduler worker</b>', $home, 'a critical check is a failure');
        self::assertStringContainsString('<span class="sy-dot warning" aria-hidden="true"></span><span><b>Follow the runs</b><span class="what" title="Missed · the scheduler worker was not running">', $home, 'a missed run is late, to handle after the failures');
        self::assertStringContainsString('<a class="sy-feed-more" href="/switchyard/headway/jobs">Jobs, those to handle first →</a>', $home);
        self::assertMatchesRegularExpression('#<div class="sy-bars" [^>]*aria-label="2 runs since midnight, 1 failed, \d+ planned until midnight\."#', $home, 'the day hour by hour');
        self::assertStringContainsString('<span class="later" style="--v: ', $home, 'the launches planned after the current hour');
        self::assertSame(1, substr_count($home, 'href="/switchyard/headway/today"'), 'the day, from the home page only: no Today item in the menu');
        self::assertStringContainsString('href="/switchyard/headway/jobs"', $home, 'the menu writes its links so');
        self::assertStringNotContainsString('sy-kpi', $home, 'no figures grid on the home page');
        self::assertStringNotContainsString('/run"', $home, 'no action from the home page');
        self::assertStringNotContainsString('/jobs/new', $home);

        $this->browser->request('GET', '/switchyard/headway/health');
        self::assertResponseRedirects('/switchyard#headway', 301, 'the health page moved to the suite\'s general page');
        self::assertDoesNotMatchRegularExpression('#class="sy-nav[^"]*" href="/switchyard/headway/health"#', $home, 'no Health item in the menu');

        $form = $this->page('/switchyard/headway/jobs/new');
        self::assertStringContainsString('fake.workflow.sync', $form);
    }

    public function testTheCalmHomePageNamesTheNextLaunch(): void
    {
        $this->beat();

        $home = $this->page('/switchyard/headway/');
        self::assertStringContainsString('<h1>All good.</h1>', $home);
        self::assertMatchesRegularExpression('#No job is failing\. No run today\.\s*Next launch: <a href="/switchyard/headway/jobs/[^"]+">[^<]+</a> at [0-9/ ]*\d\d:\d\d, in [^.]+\.#', $home);
        self::assertStringContainsString('Nothing to handle.', $home);
        self::assertStringContainsString('No run yet.', $home);
    }

    public function testTheHomePageSaysWhatIsRunning(): void
    {
        $this->beat();
        $run = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')));
        $this->storage->start($run, 'web-1:42');

        $home = $this->page('/switchyard/headway/');
        self::assertStringContainsString('<h1>All good.</h1>', $home);
        self::assertStringContainsString('One run today, one going on.', $home);
        self::assertMatchesRegularExpression('#<a class="sy-feed-row" href="/switchyard/headway/executions/'.preg_quote($run, '#').'"><span class="sy-dot running" aria-hidden="true"></span><span><b>app:import --source=erp</b><span class="what">Running · \d+ (s|min)</span></span><time#', $home);
    }

    private function beat(): void
    {
        $catalog = self::getContainer()->get(\Headway\Job\JobCatalog::class);
        \assert($catalog instanceof \Headway\Job\JobCatalog);
        foreach ($catalog->names() as $schedule) {
            $this->storage->beat($schedule, 'web-1:7');
        }
    }

    public function testOtherProductsLinkToAnExecutionThroughItsReference(): void
    {
        $id = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Manual, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')));
        $catalog = self::getContainer()->get(\Headway\Job\JobCatalog::class);
        $router = self::getContainer()->get('router');
        \assert($catalog instanceof \Headway\Job\JobCatalog && $router instanceof UrlGeneratorInterface);
        $resolver = new \Headway\Dashboard\HeadwayReferenceResolver(new \Headway\Execution\ExecutionReader($this->storage), $catalog, $router);

        $resolved = $resolver->resolve(new \Switchyard\Contracts\Reference\ObjectReference('headway', 'execution', $id));
        self::assertSame('/switchyard/headway/executions/'.$id, $resolved?->url);
        self::assertSame('Headway · app:import --source=erp · 2026-11-28 14:00', $resolved->label);
        self::assertNull($resolver->resolve(new \Switchyard\Contracts\Reference\ObjectReference('headway', 'execution', 'gone')));
        self::assertNull($resolver->resolve(new \Switchyard\Contracts\Reference\ObjectReference('fluxx', 'run', $id)));
    }

    public function testAJobOfAnotherProductShowsThatProductWithItsMark(): void
    {
        $this->storage->saveTargetJob(new TargetJob('sync_2min', 'fake.workflow.sync', '2 minutes'));
        $run = $this->storage->enqueue('screen:sync_2min', 'headway', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')));
        $this->storage->start($run, 'web-1:1');
        $this->storage->attachStarted($run, 'fake:run:run-1');

        $jobs = $this->page('/switchyard/headway/jobs');
        self::assertMatchesRegularExpression('/hw-job"><span class="hw-mark-icon" aria-hidden="true"><svg class="fake-mark".*?Prune/s', $jobs, 'the product task carries the product mark');
        self::assertMatchesRegularExpression('/<summary data-refresh-region="head-product-fake">.*?fake-mark.*?<strong>Fake/s', $jobs, 'and its maintenance group carries the product mark and name');
        self::assertDoesNotMatchRegularExpression('/fake-mark[^\n]*app:import --source=erp/', $jobs, 'a job of the application has no product mark');
        self::assertStringContainsString('<small>app:import --source=prune</small>', $jobs, 'a product task shows the command it runs, with its arguments');

        foreach (['/switchyard/headway/jobs/screen:sync_2min', '/switchyard/headway/executions', '/switchyard/headway/executions/'.$run, '/switchyard/headway/today'] as $url) {
            self::assertStringContainsString('fake-mark', $this->page($url), $url);
        }
        self::assertMatchesRegularExpression('/fake-mark.*?run run-1/s', $this->page('/switchyard/headway/executions/'.$run), 'what it started, with the product mark, its type and id when no product resolves it');
    }

    public function testTheSuiteHomeShowsHeadwaysBlockWithItsHealth(): void
    {
        if (!interface_exists(\Switchyard\Kit\Health\HealthCheckProviderInterface::class)) {
            self::markTestSkipped('The suite pages come with switchyard-kit 0.3.');
        }
        $failed = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')));
        $this->storage->finish($failed, Outcome::failure(new \RuntimeException('boom')));

        $home = $this->page('/switchyard');
        self::assertStringContainsString('<details class="sy-panel gp-prod" id="headway"', $home, 'the suite page has a block for Headway, its health');
        self::assertStringContainsString('next launch', $home, 'its headline, from the health details');
        self::assertStringContainsString('scheduler worker', $home, 'the critical check needs attention');
        self::assertStringNotContainsString("Failed 24\u{a0}h", $home, 'the figures of the day are gone from the suite page');

        $this->browser->request('GET', '/switchyard/search?q=import');
        self::assertStringContainsString('app:import --source=erp', (string) $this->browser->getResponse()->getContent());
    }

    public function testTheScreensAreInFrench(): void
    {
        $this->browser->request('GET', '/switchyard/headway/jobs', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Planifier une cible', (string) $this->browser->getResponse()->getContent());

        $this->storage->recordMissed('command:headway:detect', 'headway', new \DateTimeImmutable('2026-11-28 13:00', new \DateTimeZone('UTC')), null, 'worker_down');
        $this->browser->request('GET', '/switchyard/headway/executions', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertStringContainsString('le worker scheduler ne tournait pas', (string) $this->browser->getResponse()->getContent());
    }

    public function testAnOperatorPausesRunsAndResumesAJob(): void
    {
        $page = $this->browser->request('GET', '/switchyard/headway/jobs/command:app:import --source=erp');
        $this->browser->submit($page->selectButton('Pause')->form());
        self::assertResponseRedirects();
        self::assertTrue($this->storage->isPaused('command:app:import --source=erp'));

        $page = $this->browser->followRedirect();
        self::assertStringContainsString('The job is paused', (string) $this->browser->getResponse()->getContent());
        $this->browser->submit($page->selectButton('Run now')->form());
        self::assertSame('manual', $this->storage->lastOf('command:app:import --source=erp')?->trigger->value);

        $page = $this->browser->followRedirect();
        $this->browser->submit($page->selectButton('Resume')->form());
        self::assertFalse($this->storage->isPaused('command:app:import --source=erp'));
    }

    public function testTheExecutionsComeFiftyAPage(): void
    {
        for ($i = 0; $i < 60; ++$i) {
            $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable(\sprintf('2026-11-28 13:%02d', $i), new \DateTimeZone('UTC')));
        }

        $first = $this->page('/switchyard/headway/executions?all=1');
        self::assertStringContainsString('60 executions', $first);
        self::assertStringContainsString('1–50 of 60, newest first', $first);
        self::assertStringContainsString('aria-current="page">1</a>', $first);
        self::assertStringContainsString('href="/switchyard/headway/executions?all=1&amp;page=2"', $first, 'the next page keeps the filters');
        self::assertSame(50, substr_count($first, 'href="/switchyard/headway/executions/'));

        $second = $this->page('/switchyard/headway/executions?all=1&page=2');
        self::assertStringContainsString('51–60 of 60, newest first', $second);
        self::assertSame(10, substr_count($second, 'href="/switchyard/headway/executions/'));
        self::assertStringContainsString('13:00', $second, 'the oldest come last');

        self::assertStringContainsString('51–60 of 60', $this->page('/switchyard/headway/executions?all=1&page=9'), 'a page past the end shows the last one');
    }

    public function testTheJobsSayHowLongUntilTheirNextRun(): void
    {
        self::assertMatchesRegularExpression('/<small>in \d+ (s|min)<\/small>|<small>in \d+ h \d{2}<\/small>/', $this->page('/switchyard/headway/jobs'));
    }

    public function testAnOperatorCancelsAQueuedRunAndStopsFollowingAStartedOne(): void
    {
        $queued = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:06', new \DateTimeZone('UTC')));
        $page = $this->browser->request('GET', '/switchyard/headway/executions/'.$queued);
        self::assertStringContainsString('data-confirm=', (string) $this->browser->getResponse()->getContent());
        $this->browser->submit($page->selectButton('Cancel')->form());
        $cancelled = $this->storage->get($queued);
        self::assertSame('cancelled', $cancelled?->status->value);
        self::assertSame('cancelled_queued|web', $cancelled->note);
        self::assertFalse($this->storage->start($queued, 'web-1:1'), 'a cancelled run never starts');

        $following = $this->storage->enqueue('screen:sync', 'headway', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:00', new \DateTimeZone('UTC')));
        $this->storage->start($following, 'web-1:1');
        $this->storage->attachStarted($following, 'fake:run:run-1');
        $page = $this->browser->request('GET', '/switchyard/headway/executions/'.$following);
        $this->browser->submit($page->selectButton('Cancel')->form());
        self::assertSame('cancelled', $this->storage->get($following)?->status->value);

        $running = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:05', new \DateTimeZone('UTC')));
        $this->storage->start($running, 'web-1:1');
        $this->browser->request('GET', '/switchyard/headway/executions/'.$running);
        self::assertStringNotContainsString('headway_execution_cancel', (string) $this->browser->getResponse()->getContent());
        self::assertSame(0, $this->browser->getCrawler()->selectButton('Cancel')->count(), 'a run going on in a worker cannot be cancelled');
    }

    public function testTheListsRefreshThemselves(): void
    {
        $jobs = $this->page('/switchyard/headway/jobs');
        self::assertStringContainsString('data-refresh="standard"', $jobs);
        self::assertStringContainsString('data-refresh-region="stats"', $jobs);
        self::assertStringContainsString('data-refresh-region="rows-', $jobs, 'each group refreshes its own rows');
        $executions = $this->page('/switchyard/headway/executions');
        self::assertStringContainsString('data-refresh="standard"', $executions);
        self::assertStringContainsString('data-refresh-region="rows"', $executions);
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $this->browser->request('POST', '/switchyard/headway/jobs/command:app:import --source=erp/pause', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->storage->isPaused('command:app:import --source=erp'));
    }

    public function testAnAdminSchedulesATargetFromTheForm(): void
    {
        $page = $this->browser->request('GET', '/switchyard/headway/jobs/new');
        $form = $page->selectButton('Save the job')->form([
            'name' => 'sync_hourly',
            'target' => 'fake.workflow.sync',
            'schedule' => '0 * * * *',
            'parameters[channel]' => 'amazon',
        ]);
        $this->browser->submit($form);

        self::assertResponseRedirects();
        $saved = $this->storage->targetJob('sync_hourly');
        self::assertSame('0 * * * *', $saved?->schedule);
        self::assertSame(['channel' => 'amazon'], $saved->parameters);
        self::assertStringContainsString('every hour at :00', $this->page('/switchyard/headway/jobs/screen:sync_hourly'));
    }

    public function testAnAgentGoesFromAFailingJobToItsRunAndWhatItStarted(): void
    {
        if (!interface_exists(AgentToolInterface::class)) {
            self::markTestSkipped('The agent tools need switchyard-kit 1.10.');
        }
        $utc = new \DateTimeZone('UTC');
        $ok = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 13:00', $utc));
        $this->storage->start($ok, 'web-1:42');
        $this->storage->finish($ok, new Outcome(true, 0, 'imported 12 rows'));
        $failed = $this->storage->enqueue('command:app:import --source=erp', 'default', Trigger::Schedule, new \DateTimeImmutable('2026-11-28 14:00', $utc));
        $this->storage->start($failed, 'web-1:42');
        $this->storage->attachStarted($failed, 'fluxx:run:0e2662e5');
        $this->storage->finish($failed, new Outcome(false, 1, 'secret output never shown', 'App\Erp\TimeoutException', 'The ERP did not answer within 240 s'));
        $board = self::getContainer()->get(Board::class);
        $router = self::getContainer()->get('router');
        \assert($board instanceof Board && $router instanceof UrlGeneratorInterface);
        $context = AgentToolContext::for(baseUrl: 'https://app.example.com');
        $now = new \DateTimeImmutable('2026-11-28 14:06:00', $utc);

        $jobs = new ListJobsTool($board, $router);
        $listed = $jobs->call(AgentToolArguments::of(['attention_only' => true], $jobs->definition()->input, $now), $context)->text;
        self::assertMatchesRegularExpression('/jobs match out of \d+, those needing attention first\./', $listed);
        self::assertStringContainsString('`headway:job:command:app:import --source=erp`', $listed);
        self::assertStringContainsString('| failed | `headway:execution:'.$failed.'` | The ERP did not answer within 240 s |', $listed);

        $executions = new ListExecutionsTool($this->storage, $router);
        $listed = $executions->call(AgentToolArguments::of(['job' => 'headway:job:command:app:import --source=erp'], $executions->definition()->input, $now), $context)->text;
        self::assertStringContainsString('2 executions shown out of 2 matching in the last 24h, newest first.', $listed);
        self::assertStringContainsString('| failed | schedule |', $listed);
        self::assertStringContainsString('| 1 | `fluxx:run:0e2662e5` | App\\\\Erp\\\\TimeoutException: The ERP did not answer within 240 s |', $listed);
        self::assertStringNotContainsString('secret output', $listed);
        self::assertStringContainsString('1 executions shown out of 1', $executions->call(AgentToolArguments::of(['execution' => 'headway:execution:'.$failed], $executions->definition()->input, $now), $context)->text);

        $this->expectException(AgentToolFailure::class);
        $executions->call(AgentToolArguments::of(['execution' => 'nope'], $executions->definition()->input, $now), $context);
    }

    private function page(string $url): string
    {
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return (string) $this->browser->getResponse()->getContent();
    }
}
