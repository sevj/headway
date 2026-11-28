<?php

declare(strict_types=1);

namespace Headway\Job;

final readonly class Policies
{
    public function __construct(
        public OverlapPolicy $overlap = OverlapPolicy::Skip,
        public MissedRunPolicy $missed = MissedRunPolicy::RunOnce,
        public ?int $maxDuration = null,
    ) {
    }
}
