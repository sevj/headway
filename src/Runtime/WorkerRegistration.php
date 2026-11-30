<?php

declare(strict_types=1);

namespace Headway\Runtime;

use Headway\Execution\JobLockStoreInterface;
use Headway\Execution\WorkerName;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;

/**
 * Records each worker as it starts, so that a lock left by a worker that stopped mid-job is recognised once a
 * newer worker takes its place.
 *
 * @internal
 */
final readonly class WorkerRegistration
{
    public function __construct(private JobLockStoreInterface $locks)
    {
    }

    public function __invoke(WorkerStartedEvent $event): void
    {
        $this->locks->registerWorker(WorkerName::instance(), WorkerName::host(), (int) getmypid());
    }
}
