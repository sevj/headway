<?php

declare(strict_types=1);

namespace Headway\Execution;

/**
 * @internal
 */
final readonly class JobLock
{
    public function __construct(
        public string $jobId,
        public string $executionId,
        public string $worker,
        public \DateTimeImmutable $acquiredAt,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
