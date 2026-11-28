<?php

declare(strict_types=1);

namespace Headway\Job;

final readonly class Policies
{
    /**
     * @param int          $jitter       seconds: each run starts after a random delay up to this, to spread jobs set at the same minute
     * @param list<string> $environments the kernel environments the job runs in, empty for every one
     */
    public function __construct(
        public OverlapPolicy $overlap = OverlapPolicy::Skip,
        public MissedRunPolicy $missed = MissedRunPolicy::RunOnce,
        public ?int $maxDuration = null,
        public int $jitter = 0,
        public array $environments = [],
    ) {
    }

    public function runsIn(string $environment): bool
    {
        return [] === $this->environments || \in_array($environment, $this->environments, true);
    }
}
