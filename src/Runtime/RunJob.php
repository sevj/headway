<?php

declare(strict_types=1);

namespace Headway\Runtime;

final readonly class RunJob
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public string $executionId,
        public string $jobId,
        public string $schedule,
        public \DateTimeImmutable $scheduledAt,
        public string $trigger,
        public array $parameters = [],
    ) {
    }
}
