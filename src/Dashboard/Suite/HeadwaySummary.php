<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Dashboard\Board;
use Headway\Job\JobSource;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Summary\ProductSummary;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;
use Switchyard\Kit\Summary\SummaryFigure;
use Switchyard\Kit\Summary\SummaryLine;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Headway's card on the suite's home page: runs, failures and misses of the last 24 hours, and the next
 * runs.
 *
 * @internal
 */
final readonly class HeadwaySummary implements ProductSummaryProviderInterface
{
    public function __construct(
        private Board $board,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'headway';
    }

    public function summary(): ProductSummary
    {
        $figures = $this->board->figures();
        $executions = $this->urls->generate('headway_executions');

        $next = [];
        foreach ($this->board->jobs() as $row) {
            if (null !== $row['next'] && !$row['paused'] && JobSource::Product !== $row['job']->source) {
                $next[] = $row;
            }
        }
        usort($next, static fn (array $a, array $b): int => $a['next'] <=> $b['next']);

        $lines = [];
        foreach (\array_slice($next, 0, 3) as $row) {
            $lines[] = new SummaryLine(
                $this->translator->trans('summary.next', ['%job%' => $row['job']->label], 'headway'),
                null,
                $this->urls->generate('headway_job', ['id' => $row['job']->id]),
                $row['next'],
            );
        }

        return new ProductSummary([
            new SummaryFigure($this->translator->trans('summary.runs', [], 'headway'), (string) $figures['runs'], null, $executions),
            new SummaryFigure($this->translator->trans('summary.failed', [], 'headway'), (string) $figures['failed'], $figures['failed'] > 0 ? Tone::Bad : Tone::Ok, $this->urls->generate('headway_executions', ['status' => 'failed'])),
            new SummaryFigure($this->translator->trans('summary.missed', [], 'headway'), (string) $figures['missed'], $figures['missed'] > 0 ? Tone::Warning : Tone::Ok, $this->urls->generate('headway_executions', ['status' => 'missed'])),
        ], $lines);
    }
}
