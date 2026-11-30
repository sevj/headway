<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

use Headway\Execution\Execution;
use Headway\Job\Job;

/**
 * What Headway's home page says, in one sentence: something is failing, a job is running, or all is well and
 * the next launch is coming. A failure wins over a run going on, which wins over the calm.
 *
 * @internal
 */
final readonly class HomeStatusView
{
    public const string FAILING = 'failing';
    public const string RUNNING = 'running';
    public const string CALM = 'calm';
    public const string EMPTY = 'empty';

    /**
     * @param list<HomeProblemView> $problems
     */
    private function __construct(
        private string $state,
        private array $problems,
        private ?Execution $run,
        private ?Job $runJob,
        private int $runningCount,
        private ?Job $nextJob,
        private ?\DateTimeImmutable $nextAt,
        private \DateTimeImmutable $now,
    ) {
    }

    /**
     * @param list<HomeProblemView>                         $problems in any order: they are sorted here, oldest first
     * @param list<array{execution: Execution, job: ?Job}>  $running  the runs going on, in any order
     * @param list<array{job: Job, at: \DateTimeImmutable}> $next     the next launch of each job that is not paused
     * @param bool                                          $jobs     whether any job is declared
     */
    public static function of(array $problems, array $running, array $next, bool $jobs, \DateTimeImmutable $now): self
    {
        usort($problems, static fn (HomeProblemView $a, HomeProblemView $b): int => $a->at() <=> $b->at());
        // The run the sentence names is the latest started.
        usort($running, static fn (array $a, array $b): int => self::started($b['execution']) <=> self::started($a['execution']));
        usort($next, static fn (array $a, array $b): int => [$a['at'], $a['job']->label] <=> [$b['at'], $b['job']->label]);

        $state = match (true) {
            [] !== $problems => self::FAILING,
            [] !== $running => self::RUNNING,
            !$jobs => self::EMPTY,
            default => self::CALM,
        };

        return new self($state, $problems, $running[0]['execution'] ?? null, $running[0]['job'] ?? null, \count($running), $next[0]['job'] ?? null, $next[0]['at'] ?? null, $now);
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

    /** When the first problem began. */
    public function failingSince(): ?\DateTimeImmutable
    {
        return ($this->problems[0] ?? null)?->at();
    }

    /** The screen the one button leads to: the one that lists the oldest problem. */
    public function screen(): ?string
    {
        return ($this->problems[0] ?? null)?->screen();
    }

    /** The run the sentence names: the latest started. */
    public function run(): ?Execution
    {
        return $this->run;
    }

    /** The label of the job of that run, or its id when the job is gone. */
    public function runLabel(): ?string
    {
        return $this->runJob->label ?? $this->run?->jobId;
    }

    /** For how many seconds that run has been going on. */
    public function runSeconds(): int
    {
        return null === $this->run ? 0 : max(0, $this->now->getTimestamp() - self::started($this->run)->getTimestamp());
    }

    public function runningCount(): int
    {
        return $this->runningCount;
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
        return null === $this->nextAt ? null : $this->nextAt->getTimestamp() - $this->now->getTimestamp();
    }

    private static function started(Execution $execution): \DateTimeImmutable
    {
        return $execution->startedAt ?? $execution->scheduledAt;
    }
}
