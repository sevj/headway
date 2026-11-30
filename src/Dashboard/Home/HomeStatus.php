<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

use Headway\Dashboard\Board;
use Headway\Dashboard\SuiteHealth;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Health\HealthCheck;
use Headway\Health\HealthChecks;
use Headway\Job\JobCatalog;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reads what Headway's home page says: the jobs whose last run failed and the critical checks (a scheduler
 * worker gone silent, runs nobody picks up); else the runs going on; else the next launch.
 *
 * A missed or too long run, or a paused job, is not a failure: the screens of the jobs and executions show them.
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
        private JobCatalog $catalog,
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

        $problems = [...$this->failedJobs($rows), ...$this->criticalChecks($now)];
        $running = [];
        $next = [];
        if ([] === $problems) {
            foreach ($this->executions->running() as $execution) {
                $running[] = ['execution' => $execution, 'job' => $this->catalog->find($execution->jobId)];
            }
            // A job that runs every few minutes would always be next: the sentence names the next of the others.
            $frequent = $this->board->frequentJobs();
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
            $next = [] === $next ? $quiet : $next;
        }

        return HomeStatusView::of($problems, $running, $next, [] !== $rows, $now);
    }

    /**
     * A job is failing while its last finished run is one that failed: a later success clears it. A paused job
     * is left out: someone already took it in hand.
     *
     * @param list<JobRow> $rows
     *
     * @return list<HomeProblemView>
     */
    private function failedJobs(array $rows): array
    {
        $problems = [];
        foreach ($rows as $row) {
            $failed = $row['finished'];
            if ($row['paused'] || $row['failedInARow'] < 1 || null === $failed) {
                continue;
            }
            $detail = $failed->errorMessage ?? $failed->errorClass;
            $problems[] = new HomeProblemView(
                $row['job']->label,
                null === $detail ? null : mb_strimwidth($detail, 0, self::DETAIL_WIDTH, '…'),
                $failed->finishedAt ?? $failed->startedAt ?? $failed->scheduledAt,
                $this->urls->generate('headway_execution', ['id' => $failed->id]),
                $this->urls->generate('headway_executions', ['status' => 'failed']),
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
                SuiteHealth::url($this->urls),
            );
        }

        return $problems;
    }
}
