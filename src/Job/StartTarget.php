<?php

declare(strict_types=1);

namespace Headway\Job;

/**
 * What a job created on a schedulable target runs: start the target, then follow what it started.
 */
final readonly class StartTarget
{
    /**
     * @param array<string, string|int|bool|null> $parameters
     */
    public function __construct(
        public string $targetId,
        public array $parameters = [],
    ) {
    }
}
