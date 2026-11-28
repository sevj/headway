<?php

declare(strict_types=1);

namespace Headway\Job;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Schedule\SchedulableTarget;
use Switchyard\Contracts\Schedule\SchedulableTargetProviderInterface;
use Switchyard\Contracts\Schedule\TargetStatus;

/**
 * Every target the installed products and the host let operators schedule.
 *
 * @internal
 */
final readonly class TargetRegistry
{
    /**
     * @param iterable<SchedulableTargetProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers = [],
    ) {
    }

    /**
     * @return list<SchedulableTarget>
     */
    public function targets(): array
    {
        $targets = [];
        foreach ($this->providers as $provider) {
            $targets = [...$targets, ...$provider->targets()];
        }

        return $targets;
    }

    public function find(string $targetId): ?SchedulableTarget
    {
        return $this->entry($targetId)[1] ?? null;
    }

    /**
     * @param array<string, string|int|bool|null> $parameters
     */
    public function start(string $targetId, array $parameters, ObjectReference $cause): ?ObjectReference
    {
        $entry = $this->entry($targetId) ?? throw new \InvalidArgumentException(\sprintf('No installed product offers the target "%s".', $targetId));

        return $entry[0]->start($targetId, $parameters, $cause);
    }

    public function status(ObjectReference $started): ?TargetStatus
    {
        foreach ($this->providers as $provider) {
            if (null !== $status = $provider->status($started)) {
                return $status;
            }
        }

        return null;
    }

    /**
     * @return array{SchedulableTargetProviderInterface, SchedulableTarget}|null
     */
    private function entry(string $targetId): ?array
    {
        foreach ($this->providers as $provider) {
            foreach ($provider->targets() as $target) {
                if ($target->id === $targetId) {
                    return [$provider, $target];
                }
            }
        }

        return null;
    }
}
