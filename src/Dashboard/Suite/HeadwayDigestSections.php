<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Execution\Execution;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Job\JobCatalog;
use Switchyard\Contracts\Correlation\SectionCell;
use Switchyard\Contracts\Correlation\SectionColumn;
use Switchyard\Contracts\Correlation\SectionFact;
use Switchyard\Contracts\Correlation\SectionRow;
use Switchyard\Contracts\Correlation\SectionTable;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Digest\DigestSection;
use Switchyard\Contracts\Digest\DigestSectionProviderInterface;
use Switchyard\Contracts\Digest\DigestSectionType;
use Switchyard\Contracts\Reference\Tone;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Headway's section of the suite's digests: the executions of the period by outcome, and those that failed, were
 * missed or ran too long. A quiet period fits on one line.
 */
final readonly class HeadwayDigestSections implements DigestSectionProviderInterface
{
    public const string JOBS = 'headway.jobs';
    private const int ROWS = 10;
    /** How many executions of each troubled status are read to fill the table. */
    private const int READ = 100;
    private const array TROUBLED = [ExecutionStatus::Failed, ExecutionStatus::Missed, ExecutionStatus::TooLong];

    public function __construct(
        private ExecutionStoreInterface $executions,
        private JobCatalog $jobs,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function digestSectionTypes(): array
    {
        return [new DigestSectionType(self::JOBS, 'digest.jobs', 'headway', 'digest.jobs_description')];
    }

    public function digestSection(string $type, DigestPeriod $period, string $locale): ?DigestSection
    {
        if (self::JOBS !== $type) {
            return null;
        }

        // Scheduled from the start of the period on, less those scheduled from its end on.
        $counts = $this->executions->countByStatus($period->from);
        foreach ($this->executions->countByStatus($period->to) as $status => $count) {
            $counts[$status] = ($counts[$status] ?? 0) - $count;
        }
        $counts = array_filter($counts, static fn (int $count): bool => $count > 0);
        if ([] === $counts) {
            return null;
        }
        $count = static fn (ExecutionStatus $status): int => $counts[$status->value] ?? 0;
        $t = fn (string $key, array $parameters = []): string => $this->translator->trans('digest.'.$key, $parameters, 'headway', $locale);

        $troubled = [];
        foreach (self::TROUBLED as $status) {
            if ($count($status) > 0) {
                foreach ($this->executions->search($period->from, $status, limit: self::READ) as $execution) {
                    if ($execution->scheduledAt < $period->to) {
                        $troubled[] = $execution;
                    }
                }
            }
        }
        usort($troubled, static fn (Execution $a, Execution $b): int => $b->scheduledAt <=> $a->scheduledAt);
        $zone = new \DateTimeZone($period->timezone);

        $rows = [];
        foreach (\array_slice($troubled, 0, self::ROWS) as $execution) {
            $tone = ExecutionStatus::Failed === $execution->status ? Tone::Bad : Tone::Warning;
            $rows[] = new SectionRow([
                new SectionCell($this->jobs->find($execution->jobId)->label ?? $execution->jobId, $this->url('headway_execution', ['id' => $execution->id])),
                new SectionCell($this->translator->trans('status.'.$execution->status->value, [], 'headway', $locale), tone: $tone),
                new SectionCell($execution->scheduledAt->setTimezone($zone)->format('m-d H:i')),
                new SectionCell(self::why($execution)),
            ], $tone);
        }

        $failed = $count(ExecutionStatus::Failed);
        $missed = $count(ExecutionStatus::Missed);
        $tooLong = $count(ExecutionStatus::TooLong);
        $facts = [
            new SectionFact($t('succeeded'), (string) $count(ExecutionStatus::Succeeded), Tone::Ok),
            new SectionFact($t('failed'), (string) $failed, $failed > 0 ? Tone::Bad : Tone::Neutral),
            new SectionFact($t('missed'), (string) $missed, $missed > 0 ? Tone::Warning : Tone::Neutral),
        ];
        if ($tooLong > 0) {
            $facts[] = new SectionFact($t('too_long'), (string) $tooLong, Tone::Warning);
        }
        $skipped = $count(ExecutionStatus::SkippedOverlap);
        if ($skipped > 0) {
            $facts[] = new SectionFact($t('skipped_overlap'), (string) $skipped);
        }
        $more = $failed + $missed + $tooLong - \count($rows);

        return new DigestSection(
            title: $t('jobs'),
            tone: $failed > 0 ? Tone::Bad : ($missed + $tooLong > 0 ? Tone::Warning : Tone::Ok),
            count: array_sum($counts),
            facts: $facts,
            table: [] === $rows ? null : new SectionTable([
                new SectionColumn($t('col.job')),
                new SectionColumn($t('col.status')),
                new SectionColumn($t('col.scheduled'), true),
                new SectionColumn($t('col.why')),
            ], $rows),
            url: $this->url('headway_executions', $failed > 0 ? ['status' => 'failed'] : []),
            urlLabel: $more > 0 ? $t('more', ['%count%' => $more]) : $t('all'),
        );
    }

    private static function why(Execution $execution): string
    {
        $why = $execution->errorMessage ?? $execution->note ?? (null !== $execution->exitCode && 0 !== $execution->exitCode ? 'exit '.$execution->exitCode : '');

        return mb_strimwidth(trim(preg_replace('/\s+/', ' ', $why) ?? ''), 0, 120, '…');
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(string $route, array $parameters = []): ?string
    {
        try {
            return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (\Throwable) {
            return null;
        }
    }
}
