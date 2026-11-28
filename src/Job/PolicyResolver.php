<?php

declare(strict_types=1);

namespace Headway\Job;

/**
 * @internal
 */
final readonly class PolicyResolver
{
    /**
     * @param array<string, array{overlap?: ?string, missed?: ?string, max_duration?: ?int}> $jobs overrides keyed by job id
     */
    public function __construct(
        private Policies $defaults = new Policies(),
        private array $jobs = [],
    ) {
    }

    public function for(string $jobId): Policies
    {
        $override = $this->jobs[$jobId] ?? [];

        return new Policies(
            isset($override['overlap']) ? OverlapPolicy::from($override['overlap']) : $this->defaults->overlap,
            isset($override['missed']) ? MissedRunPolicy::from($override['missed']) : $this->defaults->missed,
            \array_key_exists('max_duration', $override) ? $override['max_duration'] : $this->defaults->maxDuration,
        );
    }
}
