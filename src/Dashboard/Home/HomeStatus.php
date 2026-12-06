<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

use Headway\Dashboard\Board;
use Headway\Dashboard\SuiteHealth;
use Headway\Execution\ByHour;
use Headway\Execution\Execution;
use Headway\Execution\ExecutionBatchInterface;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Health\HealthCheck;
use Headway\Health\HealthChecks;
use Switchyard\Ui\Chart\DayPulse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reads Headway's day for its home page: the jobs whose last run failed, did not start or runs too long, and the
 * critical checks; the runs of the day counted by hour in one query, with the launches planned until midnight;
 * the runs going on and the last that ended of each job, already read for the jobs.
 *
 * @internal
 *
 * @phpstan-import-type JobRow from Board
 */
final readonly class HomeStatus
{
    private const int DETAIL_WIDTH = 120;

    public function __construct(
        private Board $board,
        private ExecutionStoreInterface $executions,
        private HealthChecks $health,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function current(): HomeStatusView
    {
        $now = $this->board->now();
        $rows = $this->board->jobs();
        $labels = [];
        foreach ($rows as $row) {
            $labels[$row['job']->id] = $row['job']->label;
        }

        $start = DayPulse::startOfDay($now);
        $end = $start->modify('+1 day');
        $pulse = DayPulse::fromUtcHours($now, $this->executions instanceof ExecutionBatchInterface
            ? $this->executions->countByHour($start, $end)
            : ByHour::count($this->executions->between($start, $end)))
            ->withPlanned($this->board->plannedByHour($now));

        $running = $this->executions->running();
        usort($running, static fn (Execution $a, Execution $b): int => self::started($b) <=> self::started($a));

        return HomeStatusView::of(
            [...$this->jobProblems($rows, $now), ...$this->criticalChecks($now)],
            $pulse,
            \count($running),
            [
                ...array_map(fn (Execution $execution): HomeRowView => $this->row($execution, $labels, $now), $running),
                ...array_map(fn (Execution $execution): HomeRowView => $this->row($execution, $labels, $now), $this->lastEnded($rows)),
            ],
            $this->next($rows),
            [] !== $rows,
        );
    }

    /**
     * A job needs someone while its last finished run failed, did not start or runs past its maximum duration: a
     * later success clears it. A paused job is left out: someone already took it in hand.
     *
     * @param list<JobRow> $rows
     *
     * @return list<HomeProblemView>
     */
    private function jobProblems(array $rows, \DateTimeImmutable $now): array
    {
        $problems = [];
        foreach ($rows as $row) {
            $finished = $row['finished'];
            if ($row['paused'] || 0 === $row['attention'] || null === $finished) {
                continue;
            }
            $failed = ExecutionStatus::Failed === $finished->status;
            $detail = $failed ? $finished->errorMessage ?? $finished->errorClass : $this->what($finished, $now);
            $problems[] = new HomeProblemView(
                $row['job']->label,
                null === $detail ? null : mb_strimwidth($detail, 0, self::DETAIL_WIDTH, '…'),
                $finished->finishedAt ?? $finished->startedAt ?? $finished->scheduledAt,
                $this->urls->generate('headway_execution', ['id' => $finished->id]),
                $failed ? 'bad' : 'warning',
            );
        }

        return $problems;
    }

    /**
     * @return list<HomeProblemView>
     */
    private function criticalChecks(\DateTimeImmutable $now): array
    {
        $problems = [];
        foreach ($this->health->all() as $check) {
            if (HealthCheck::CRITICAL !== $check->status) {
                continue;
            }
            $detail = '' === $check->message ? $check->detail : $this->translator->trans($check->message, $check->params, 'headway');
            $problems[] = new HomeProblemView(
                ucfirst($this->translator->trans('health.check.'.$check->id, [], 'headway')),
                mb_strimwidth($detail, 0, self::DETAIL_WIDTH, '…'),
                $now,
                SuiteHealth::url($this->urls),
            );
        }

        return $problems;
    }

    /**
     * The last ended run of each job, the latest first: a job that runs every minute takes one line, not all.
     *
     * @param list<JobRow> $rows
     *
     * @return list<Execution>
     */
    private function lastEnded(array $rows): array
    {
        $ended = [];
        foreach ($rows as $row) {
            if (null !== $row['finished'] && $row['finished']->status->isFinished()) {
                $ended[] = $row['finished'];
            }
        }
        usort($ended, static fn (Execution $a, Execution $b): int => ($b->finishedAt ?? $b->scheduledAt) <=> ($a->finishedAt ?? $a->scheduledAt));

        return \array_slice($ended, 0, HomeStatusView::LINES);
    }

    /**
     * The next launch of each job that is not paused. A job that runs every few minutes would always be next: the
     * sentence names the next of the others, when there are some.
     *
     * @param list<JobRow> $rows
     *
     * @return list<array{job: \Headway\Job\Job, at: \DateTimeImmutable}>
     */
    private function next(array $rows): array
    {
        $frequent = $this->board->frequentJobs();
        $next = [];
        $quiet = [];
        foreach ($rows as $row) {
            if ($row['paused'] || null === $row['next']) {
                continue;
            }
            if (\in_array($row['job']->id, $frequent, true)) {
                $quiet[] = ['job' => $row['job'], 'at' => $row['next']];
            } else {
                $next[] = ['job' => $row['job'], 'at' => $row['next']];
            }
        }

        return [] === $next ? $quiet : $next;
    }

    /**
     * @param array<string, string> $labels the jobs' labels by id
     */
    private function row(Execution $execution, array $labels, \DateTimeImmutable $now): HomeRowView
    {
        $going = !$execution->status->isFinished();

        return new HomeRowView(
            $labels[$execution->jobId] ?? $execution->jobId,
            $this->what($execution, $now),
            $going ? self::started($execution) : $execution->finishedAt ?? $execution->scheduledAt,
            $this->urls->generate('headway_execution', ['id' => $execution->id]),
            $execution->status->tone(),
        );
    }

    /** The status, then for how long it has been going on, how long it took, or why it did not run. */
    private function what(Execution $execution, \DateTimeImmutable $now): string
    {
        $status = ucfirst($this->translator->trans('status.'.$execution->status->value, [], 'headway'));
        if (!$execution->status->isFinished()) {
            // A run going on is told to the second: "0 ms" would read as a run that took no time.
            return $status.' · '.$this->duration(1000 * max(1, $now->getTimestamp() - self::started($execution)->getTimestamp()));
        }
        if (null !== $execution->note) {
            [$code, $value] = explode('|', $execution->note, 2) + [1 => ''];

            return $status.' · '.$this->translator->trans('note.'.$code, ['%value%' => $value], 'headway');
        }

        return null === $execution->durationMs ? $status : $status.' · '.$this->duration($execution->durationMs);
    }

    private function duration(int $ms): string
    {
        $seconds = intdiv($ms, 1000);

        return match (true) {
            $ms < 1000 => $this->translator->trans('home.duration.milliseconds', ['%count%' => $ms], 'headway'),
            $seconds < 60 => $this->translator->trans('home.duration.seconds', ['%count%' => $seconds], 'headway'),
            $seconds < 3600 => $this->translator->trans('home.duration.minutes', ['%count%' => intdiv($seconds, 60)], 'headway'),
            default => $this->translator->trans('home.duration.hours', ['%hours%' => intdiv($seconds, 3600), '%minutes%' => \sprintf('%02d', intdiv($seconds % 3600, 60))], 'headway'),
        };
    }

    private static function started(Execution $execution): \DateTimeImmutable
    {
        return $execution->startedAt ?? $execution->scheduledAt;
    }
}
