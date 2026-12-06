<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The execution this job worker is running right now, so what the job does (an outbound call through
 * Signalbox) can name it as its cause.
 *
 * @internal
 */
final class ExecutionInProgress implements ResetInterface
{
    private ?string $executionId = null;

    private ?string $jobId = null;

    public function start(string $executionId, ?string $jobId = null): void
    {
        $this->executionId = $executionId;
        $this->jobId = $jobId;
    }

    public function end(): void
    {
        $this->executionId = null;
        $this->jobId = null;
    }

    /**
     * The job of the execution running, when the worker named it.
     */
    public function job(): ?string
    {
        return $this->jobId;
    }

    public function current(): ?string
    {
        return $this->executionId;
    }

    public function reset(): void
    {
        $this->end();
    }
}
