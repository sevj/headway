<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Switchyard\Contracts\Correlation\CurrentCauseProviderInterface;
use Switchyard\Contracts\Link\CurrentOriginProviderInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Reference\ObjectReference;

/**
 * ExecutionCause, with the job the execution belongs to ("headway:job:{id}"), registered instead of it when
 * switchyard-contracts has CurrentOriginProviderInterface: Signalbox then counts a job's calls on the job's link,
 * one row per job rather than one per execution.
 *
 * @internal
 */
final readonly class ExecutionOriginCause implements CurrentCauseProviderInterface, CurrentOriginProviderInterface
{
    private ExecutionCause $cause;

    public function __construct(private ExecutionInProgress $execution)
    {
        $this->cause = new ExecutionCause($execution);
    }

    public function currentCause(): ?ObjectReference
    {
        return $this->cause->currentCause();
    }

    public function currentOrigin(): ?LinkEnd
    {
        $job = null === $this->execution->current() ? null : $this->execution->job();

        return null === $job ? null : LinkEnd::fromString('headway:job:'.$job);
    }
}
