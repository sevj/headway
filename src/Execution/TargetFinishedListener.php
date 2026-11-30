<?php

declare(strict_types=1);

namespace Headway\Execution;

use Switchyard\Contracts\Schedule\TargetFinished;

/**
 * @internal
 */
final readonly class TargetFinishedListener
{
    public function __construct(private Detector $detector)
    {
    }

    public function __invoke(TargetFinished $finished): void
    {
        $this->detector->targetFinished($finished->started);
    }
}
