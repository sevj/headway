<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Dashboard;

use Headway\Dashboard\Suite\HeadwayDigestSections;
use Headway\Execution\Outcome;
use Headway\Execution\Trigger;
use Headway\Job\JobCatalog;
use Headway\Job\JobDescriber;
use Headway\Tests\Unit\StorageTestCase;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Reference\Tone;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\IdentityTranslator;

final class HeadwayDigestSectionsTest extends StorageTestCase
{
    public function testThePeriodCountsTheExecutionsAndListsThoseInTrouble(): void
    {
        $this->ran('app.shipments', '-50 minutes', new Outcome(true));
        $this->ran('app.shipments', '-20 minutes', Outcome::failure(new \RuntimeException("Carrier\n down.")));
        $this->ran('app.prices', '-5 minutes', new Outcome(true));
        $this->ran('app.stock', '-2 hours', Outcome::failure(new \RuntimeException('Before the period.')));
        $missed = $this->storage->enqueue('app.stock', '* * * * *', Trigger::Schedule, $this->at('-30 minutes'));
        $this->storage->markMissed($missed, 'No worker.');

        $section = $this->sections()->digestSection(HeadwayDigestSections::JOBS, $this->period(), 'en');

        self::assertNotNull($section);
        self::assertSame(Tone::Bad, $section->tone);
        self::assertSame(4, $section->count);
        self::assertSame(['2', '1', '1'], array_map(static fn ($fact): string => $fact->value, $section->facts));
        self::assertNotNull($section->table);
        self::assertSame(['app.shipments', 'app.stock'], array_map(static fn ($row): string => $row->cells[0]->text, $section->table->rows), 'the latest first');
        self::assertSame('Carrier down.', $section->table->rows[0]->cells[3]->text);
        self::assertSame('No worker.', $section->table->rows[1]->cells[3]->text);
        self::assertSame('/headway_executions?status=failed', $section->url);
    }

    public function testAQuietPeriodHasNothingToSay(): void
    {
        $this->ran('app.stock', '-2 hours', new Outcome(true));

        self::assertNull($this->sections()->digestSection(HeadwayDigestSections::JOBS, $this->period(), 'en'));
        self::assertNull($this->sections()->digestSection('headway.unknown', $this->period(), 'en'));
    }

    private function ran(string $job, string $at, Outcome $outcome): void
    {
        $id = $this->storage->enqueue($job, '* * * * *', Trigger::Schedule, $this->at($at));
        $this->storage->start($id, 'worker:1');
        $this->storage->finish($id, $outcome);
    }

    private function period(): DigestPeriod
    {
        return new DigestPeriod($this->at('-1 hour'), $this->at('+1 minute'), 'UTC');
    }

    private function sections(): HeadwayDigestSections
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/'.$route.([] === $parameters ? '' : '?'.http_build_query($parameters)));

        return new HeadwayDigestSections($this->storage, new JobCatalog(new ServiceLocator([]), [], new JobDescriber()), new IdentityTranslator(), $urls);
    }
}
