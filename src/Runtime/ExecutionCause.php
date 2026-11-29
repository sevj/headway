<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Switchyard\Contracts\Correlation\CurrentCauseProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;

/**
 * While a job runs, tells the Switchyard products that its execution is the cause of what they record:
 * "headway:execution:{id}". Signalbox links each outbound call to the job execution that made it.
 *
 * @internal
 */
final readonly class ExecutionCause implements CurrentCauseProviderInterface
{
    public function __construct(private ExecutionInProgress $execution)
    {
    }

    public function currentCause(): ?ObjectReference
    {
        $id = $this->execution->current();

        return null === $id ? null : new ObjectReference('headway', 'execution', $id);
    }
}
