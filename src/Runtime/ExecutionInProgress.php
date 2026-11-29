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

    public function start(string $executionId): void
    {
        $this->executionId = $executionId;
    }

    public function end(): void
    {
        $this->executionId = null;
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
