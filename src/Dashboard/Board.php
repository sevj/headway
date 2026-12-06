<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Headway\Execution\DrawnBetween;
use Headway\Execution\Execution;
use Headway\Execution\ExecutionBatchInterface;
use Headway\Execution\ExecutionReader;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\TargetJob;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Job\Job;
use Headway\Job\JobCatalog;
use Headway\Job\PolicyResolver;
use Headway\Job\TargetRegistry;
use Psr\Clock\ClockInterface;

/**
 * Prepares what the screens show. Controllers stay thin; templates only lay it out.
 *
 * @internal
 *
 * @phpstan-type JobRow array{job: Job, launches: string, words: array{key: string, params: array<string, string|int>, expression: string}, next: ?\DateTimeImmutable, left: ?int, last: ?Execution, strip: list<string>, paused: bool, pausedBy: ?array{paused_at: \DateTimeImmutable, paused_by: string}, attention: int, finished: ?Execution, failedInARow: int}
 * @phpstan-type Lane array{job: Job, words: array{key: string, params: array<string, string|int>, expression: string}, frequent: bool, runs: list<array{at: float, width: float, tone: string, title: string}>, marks: list<float>, band: ?array{from: float, width: float, tone: string}, future: ?array{from: float, width: float}, paused: bool, attention: bool}
 */
final readonly class Board
{
    public const int STRIP = 20;
    public const int FREQUENT = 300;
    public const int DENSE = 900;
    /** Executions on a page of the executions screen. */
    public const int PAGE = 50;

    public function __construct(
        private JobCatalog $catalog,
        private ExecutionStoreInterface $executions,
        private JobStateStoreInterface $states,
        private PolicyResolver $policies,
        private ClockInterface $clock,
        private TargetJobStoreInterface $targetJobs,
        private TargetRegistry $targets,
        private ExecutionReader $reader,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * @return list<JobRow>
     */
    public function jobs(): array
    {
        $now = $this->now();
        $paused = $this->states->paused();
        $rows = [];
        $jobs = $this->catalog->jobs();
        $recent = $this->reader->recentOfEach(array_map(static fn (Job $job): string => $job->id, $jobs), self::STRIP);
        foreach ($jobs as $job) {
            $history = $recent[$job->id] ?? [];
            $last = $history[0] ?? null;
            $finished = null;
            foreach ($history as $execution) {
                if ($execution->status->isFinished() || ExecutionStatus::TooLong === $execution->status) {
                    $finished = $execution;
                    break;
                }
            }
            $attention = match ($finished?->status) {
                ExecutionStatus::Failed => 2,
                ExecutionStatus::Missed, ExecutionStatus::TooLong => 1,
                default => 0,
            };
            $failedInARow = 0;
            foreach ($history as $execution) {
                if (!$execution->status->isFinished() && ExecutionStatus::TooLong !== $execution->status) {
                    continue;
                }
                if (ExecutionStatus::Failed !== $execution->status) {
                    break;
                }
                ++$failedInARow;
            }
            $rows[] = [
                'job' => $job,
                'launches' => $this->launches($job),
                'words' => ScheduleWords::of($job->trigger),
                'next' => $next = $job->nextRuns($now, 1)[0] ?? null,
                'left' => null === $next ? null : $next->getTimestamp() - $now->getTimestamp(),
                'last' => $last,
                'strip' => array_reverse(array_map(static fn (Execution $execution): string => $execution->status->tone(), $history)),
                'paused' => isset($paused[$job->id]),
                'pausedBy' => $paused[$job->id] ?? null,
                'attention' => $attention,
                'finished' => $finished,
                'failedInARow' => $failedInARow,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$b['attention'], $a['next'] ?? new \DateTimeImmutable('9999-12-31')] <=> [$a['attention'], $b['next'] ?? new \DateTimeImmutable('9999-12-31')]);

        return $rows;
    }

    /**
     * How many jobs are planned, how many of them are paused, and the next launch of the others.
     *
     * @return array{jobs: int, paused: int, next: ?\DateTimeImmutable}
     */
    public function plan(): array
    {
        $now = $this->now();
        $paused = $this->states->paused();
        $jobs = $this->catalog->jobs();
        $next = null;
        $count = 0;
        foreach ($jobs as $job) {
            if (isset($paused[$job->id])) {
                ++$count;
                continue;
            }
            $at = $job->nextRuns($now, 1)[0] ?? null;
            if (null !== $at && (null === $next || $at < $next)) {
                $next = $at;
            }
        }

        return ['jobs' => \count($jobs), 'paused' => $count, 'next' => $next];
    }

    /**
     * The launches planned from the next hour to midnight, by hour of the day (0 to 23), for the paused jobs left
     * out. A job that runs every few minutes is counted from its interval rather than launch by launch: one every
     * ten seconds would otherwise compute thousands of dates.
     *
     * @return array<int, int>
     */
    public function plannedByHour(\DateTimeImmutable $now): array
    {
        $from = $now->setTime((int) $now->format('G'), 0)->modify('+1 hour');
        $end = $now->setTime(0, 0)->modify('+1 day');
        $paused = $this->states->paused();
        $planned = [];
        foreach ($from < $end ? $this->catalog->jobs() : [] as $job) {
            if (isset($paused[$job->id])) {
                continue;
            }
            $interval = $this->interval($job);
            if ($interval <= self::FREQUENT) {
                for ($hour = $from; $hour < $end; $hour = $hour->modify('+1 hour')) {
                    $planned[(int) $hour->format('G')] = ($planned[(int) $hour->format('G')] ?? 0) + intdiv(3600, max(1, $interval));
                }
                continue;
            }
            // The trigger gives the run after a time: starting a second early keeps a launch on the hour.
            $at = $from->modify('-1 second');
            while (null !== $at = $job->trigger->getNextRunDate($at)) {
                if ($at >= $end) {
                    break;
                }
                $hour = (int) $at->setTimezone($now->getTimezone())->format('G');
                $planned[$hour] = ($planned[$hour] ?? 0) + 1;
            }
        }

        return $planned;
    }

    /**
     * @return array<string, int> runs, failed and missed in the last 24 hours, and the jobs
     */
    public function figures(): array
    {
        $counts = $this->executions->countByStatus($this->now()->modify('-24 hours'));

        return [
            'runs' => array_sum($counts),
            'failed' => $counts[ExecutionStatus::Failed->value] ?? 0,
            'missed' => $counts[ExecutionStatus::Missed->value] ?? 0,
        ];
    }

    /**
     * What a job launches, for the line under its name: the target's label and the parameters it is started
     * with, or the console command with its arguments.
     */
    public function launches(Job $job): string
    {
        if (null !== $job->targetId) {
            $label = $this->targets->find($job->targetId)->label ?? $job->targetId;

            return [] === $job->parameters ? $label : $label.' · '.self::parameters($job->parameters);
        }
        if (null !== $job->command) {
            return $job->command;
        }

        $colon = strpos($job->id, ':');

        return false === $colon ? $job->id : substr($job->id, $colon + 1);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public static function parameters(array $parameters): string
    {
        $pairs = [];
        foreach ($parameters as $name => $value) {
            $pairs[] = $name.' = '.match (true) {
                \is_bool($value) => $value ? 'true' : 'false',
                null === $value => 'null',
                \is_scalar($value) => (string) $value,
                default => (string) json_encode($value),
            };
        }

        return implode(' · ', $pairs);
    }

    /**
     * @return array{job: Job, words: array{key: string, params: array<string, string|int>, expression: string}, policies: \Headway\Job\Policies, next: list<\DateTimeImmutable>, history: list<Execution>, durations: list<array{height: int, tone: string}>, paused: ?array{paused_at: \DateTimeImmutable, paused_by: string}, target: ?TargetJob, targetLabel: ?string, parameters: string, failedInARow: int}|null
     */
    public function job(string $jobId): ?array
    {
        $job = $this->catalog->find($jobId);
        if (null === $job) {
            return null;
        }

        $history = $this->executions->recent($job->id, 30);
        $policies = $this->policies->for($job->id);
        $longest = max(1, $policies->maxDuration ? $policies->maxDuration * 1000 : 0, ...array_map(static fn (Execution $execution): int => $execution->durationMs ?? 0, $history));
        $failedInARow = 0;
        foreach ($history as $execution) {
            if (ExecutionStatus::Failed !== $execution->status) {
                break;
            }
            ++$failedInARow;
        }
        $target = str_starts_with($job->id, TargetJob::ID_PREFIX) ? $this->targetJobs->targetJob(substr($job->id, \strlen(TargetJob::ID_PREFIX))) : null;

        return [
            'job' => $job,
            'words' => ScheduleWords::of($job->trigger),
            'policies' => $policies,
            'next' => $job->nextRuns($this->now(), 10),
            'history' => $history,
            'durations' => array_reverse(array_map(static fn (Execution $execution): array => [
                'height' => max(4, (int) round(100 * ($execution->durationMs ?? 0) / $longest)),
                'tone' => $execution->status->tone(),
            ], $history)),
            'paused' => $this->states->paused()[$job->id] ?? null,
            'target' => $target,
            'targetLabel' => null === $job->targetId ? null : ($this->targets->find($job->targetId)->label ?? $job->targetId),
            'parameters' => self::parameters($job->parameters),
            'failedInARow' => $failedInARow,
        ];
    }

    /**
     * Jobs that run every 5 minutes or more often: their successes are hidden by default, and the
     * timeline draws them as a band.
     *
     * @return list<string>
     */
    public function frequentJobs(): array
    {
        return array_values(array_map(static fn (Job $job): string => $job->id, array_filter($this->catalog->jobs(), $this->isFrequent(...))));
    }

    /**
     * @return list<Execution>
     */
    public function executions(?ExecutionStatus $status, ?string $jobId, bool $hideFrequent, int $days = 1): array
    {
        return $this->executions->search($this->now()->modify(\sprintf('-%d days', $days)), $status, $jobId, $hideFrequent ? $this->frequentJobs() : [], 200);
    }

    /**
     * One page of the executions screen, newest first, with how many executions match.
     *
     * @return array{items: list<Execution>, total: int, page: int, pages: int}
     */
    public function executionPage(?ExecutionStatus $status, ?string $jobId, bool $hideFrequent, int $days, int $page): array
    {
        $since = $this->now()->modify(\sprintf('-%d days', $days));
        $quiet = $hideFrequent ? $this->frequentJobs() : [];
        $total = $this->executions->count($since, $status, $jobId, $quiet);
        $pages = max(1, (int) ceil($total / self::PAGE));
        $page = max(1, min($pages, $page));

        return [
            'items' => $this->executions->search($since, $status, $jobId, $quiet, self::PAGE, ($page - 1) * self::PAGE),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * @return array{day: \DateTimeImmutable, now: ?float, lanes: list<Lane>}
     */
    public function day(int $offset = 0): array
    {
        $now = $this->now();
        $day = $now->setTime(0, 0)->modify(\sprintf('%+d days', $offset));
        $end = $day->modify('+1 day');
        $length = (float) ($end->getTimestamp() - $day->getTimestamp());
        $at = static fn (\DateTimeImmutable $time): float => round(100 * ($time->getTimestamp() - $day->getTimestamp()) / $length, 3);

        // A frequent job's successes draw nothing but its band: the store leaves them out, except the first.
        $quiet = array_values(array_map(static fn (Job $job): string => $job->id, array_filter([...$this->catalog->jobs()], $this->isFrequent(...))));
        $byJob = [];
        foreach ($this->executions instanceof ExecutionBatchInterface ? $this->executions->drawnBetween($day, $end, $quiet) : DrawnBetween::filter($this->executions->between($day, $end), $quiet) as $execution) {
            $byJob[$execution->jobId][] = $execution;
        }
        $paused = $this->states->paused();

        $lanes = [];
        foreach ($this->catalog->jobs() as $job) {
            $frequent = $this->isFrequent($job);
            $runs = [];
            $attention = false;
            $first = null;
            foreach ($byJob[$job->id] ?? [] as $execution) {
                $first ??= $execution->startedAt ?? $execution->scheduledAt;
                $tone = $execution->status->tone();
                if ($frequent && 'ok' === $tone) {
                    continue;
                }
                $attention = $attention || \in_array($tone, ['bad', 'warning'], true);
                $start = $execution->startedAt ?? $execution->scheduledAt;
                $runs[] = [
                    'at' => $at($start),
                    'width' => round(100 * max(0, $execution->durationMs ?? 0) / 1000 / $length, 3),
                    'tone' => $tone,
                    'title' => $execution->scheduledAt->setTimezone($now->getTimezone())->format('H:i').' · '.$execution->status->value,
                ];
            }

            $marks = [];
            $band = null;
            $future = null;
            if ($frequent && null !== $first) {
                $from = $at($first);
                $band = ['from' => $from, 'width' => max(0.0, min(100.0, $at(max($day, min($now, $end)))) - $from), 'tone' => isset($paused[$job->id]) ? 'off' : 'ok'];
            }
            if (!isset($paused[$job->id]) && $now < $end && $this->interval($job) <= self::DENSE) {
                $from = $at(max($now, $day));
                $future = ['from' => $from, 'width' => 100.0 - $from];
            } elseif (!isset($paused[$job->id])) {
                foreach ($job->nextRuns(max($now, $day->modify('-1 second')), 48) as $next) {
                    if ($next >= $end) {
                        break;
                    }
                    $marks[] = $at($next);
                }
            }

            if ([] === $runs && [] === $marks && null === $band && null === $future) {
                continue;
            }
            $lanes[] = ['job' => $job, 'words' => ScheduleWords::of($job->trigger), 'frequent' => $frequent, 'runs' => $runs, 'marks' => $marks, 'band' => $band, 'future' => $future, 'paused' => isset($paused[$job->id]), 'attention' => $attention];
        }

        usort($lanes, static fn (array $a, array $b): int => [$b['attention'], $a['job']->id] <=> [$a['attention'], $b['job']->id]);

        return ['day' => $day, 'now' => $now >= $day && $now < $end ? $at($now) : null, 'lanes' => $lanes];
    }

    public function execution(string $id): ?Execution
    {
        return $this->executions->get($id);
    }

    private function isFrequent(Job $job): bool
    {
        return $this->interval($job) <= self::FREQUENT;
    }

    /**
     * Seconds between the next two runs, PHP_INT_MAX when there are not two.
     */
    private function interval(Job $job): int
    {
        $runs = $job->nextRuns($this->now(), 2);

        return 2 === \count($runs) ? $runs[1]->getTimestamp() - $runs[0]->getTimestamp() : \PHP_INT_MAX;
    }
}
