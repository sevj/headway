<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

use Headway\Job\Job;
use Switchyard\Ui\Chart\DayPulse;

/**
 * Headway's day, as its home page tells it: a verdict (something is failing, a job is late or stuck, all is well,
 * or nothing is declared), the runs of the day hour by hour with those planned until midnight, what needs someone
 * and what goes on.
 *
 * @internal
 */
final readonly class HomeStatusView
{
    public const string FAILING = 'failing';
    public const string LATE = 'late';
    public const string CALM = 'calm';
    public const string EMPTY = 'empty';

    /** The lines a list shows before its link to the full screen. */
    public const int LINES = 5;

    /**
     * @param list<HomeProblemView> $problems
     * @param list<HomeRowView>     $rows
     */
    private function __construct(
        private string $state,
        private array $problems,
        private DayPulse $pulse,
        private int $runningCount,
        private array $rows,
        private ?Job $nextJob,
        private ?\DateTimeImmutable $nextAt,
    ) {
    }

    /**
     * @param list<HomeProblemView>                         $problems     in any order: sorted here, the failures first, then the oldest
     * @param int                                           $runningCount how many runs are going on
     * @param list<HomeRowView>                             $rows         the runs going on, then the last that ended
     * @param list<array{job: Job, at: \DateTimeImmutable}> $next         the next launch of each job the sentence may name
     * @param bool                                          $jobs         whether any job is declared
     */
    public static function of(array $problems, DayPulse $pulse, int $runningCount, array $rows, array $next, bool $jobs): self
    {
        usort($problems, static fn (HomeProblemView $a, HomeProblemView $b): int => ['bad' !== $a->tone(), $a->at()] <=> ['bad' !== $b->tone(), $b->at()]);
        usort($next, static fn (array $a, array $b): int => [$a['at'], $a['job']->label] <=> [$b['at'], $b['job']->label]);

        $state = match (true) {
            [] !== $problems && 'bad' === $problems[0]->tone() => self::FAILING,
            [] !== $problems => self::LATE,
            !$jobs => self::EMPTY,
            default => self::CALM,
        };

        return new self($state, $problems, $pulse, $runningCount, \array_slice($rows, 0, self::LINES), $next[0]['job'] ?? null, $next[0]['at'] ?? null);
    }

    public function state(): string
    {
        return $this->state;
    }

    /**
     * @return list<HomeProblemView>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    /**
     * The problems the page lists: the failures first, then the oldest.
     *
     * @return list<HomeProblemView>
     */
    public function shownProblems(): array
    {
        return \array_slice($this->problems, 0, self::LINES);
    }

    /** How many problems the verdict counts: the failures when there are some, else the late or stuck jobs. */
    public function verdictCount(): int
    {
        $failures = \count(array_filter($this->problems, static fn (HomeProblemView $problem): bool => 'bad' === $problem->tone()));

        return 0 === $failures ? \count($this->problems) : $failures;
    }

    /** When the oldest problem the verdict counts began: the first, as they are sorted. */
    public function since(): ?\DateTimeImmutable
    {
        return ($this->problems[0] ?? null)?->at();
    }

    public function pulse(): DayPulse
    {
        return $this->pulse;
    }

    public function runningCount(): int
    {
        return $this->runningCount;
    }

    /**
     * Runs that failed today while no job is failing any more: a later run of each succeeded.
     */
    public function recoveredToday(): int
    {
        return self::FAILING === $this->state ? 0 : $this->pulse->failures();
    }

    /**
     * @return list<HomeRowView>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /** The job launched next, for the calm sentence. */
    public function nextJob(): ?Job
    {
        return $this->nextJob;
    }

    public function nextAt(): ?\DateTimeImmutable
    {
        return $this->nextAt;
    }

    /** Seconds until the next launch. */
    public function nextLeft(): ?int
    {
        return null === $this->nextAt ? null : $this->nextAt->getTimestamp() - $this->pulse->now->getTimestamp();
    }
}
