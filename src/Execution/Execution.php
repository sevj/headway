<?php

declare(strict_types=1);

namespace Headway\Execution;

final readonly class Execution
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public string $id,
        public string $jobId,
        public string $schedule,
        public Trigger $trigger,
        public ExecutionStatus $status,
        public \DateTimeImmutable $scheduledAt,
        public \DateTimeImmutable $enqueuedAt,
        public ?string $operator = null,
        public ?\DateTimeImmutable $startedAt = null,
        public ?\DateTimeImmutable $finishedAt = null,
        public ?int $durationMs = null,
        public ?string $worker = null,
        public ?int $exitCode = null,
        public ?string $output = null,
        public ?string $errorClass = null,
        public ?string $errorMessage = null,
        public bool $overran = false,
        public int $missedCount = 0,
        public ?\DateTimeImmutable $missedUntil = null,
        public array $parameters = [],
        public ?string $note = null,
        public ?string $startedRef = null,
    ) {
    }
}
