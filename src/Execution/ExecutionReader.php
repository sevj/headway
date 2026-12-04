<?php

declare(strict_types=1);

namespace Headway\Execution;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The executions a page names, read together: the screens and the other products' pages show many at once. What
 * was preloaded is kept until the end of the request.
 *
 * @internal
 */
final class ExecutionReader implements ResetInterface
{
    /** @var array<string, Execution|null> */
    private array $preloaded = [];

    public function __construct(private readonly ExecutionStoreInterface $store)
    {
    }

    /**
     * @param list<string> $executionIds
     */
    public function preload(array $executionIds): void
    {
        $missing = array_values(array_filter(array_unique($executionIds), fn (string $id): bool => !\array_key_exists($id, $this->preloaded)));
        if ([] === $missing || !$this->store instanceof ExecutionBatchInterface) {
            return;
        }
        $this->preloaded += $this->store->getEach($missing) + array_fill_keys($missing, null);
    }

    public function get(string $executionId): ?Execution
    {
        return \array_key_exists($executionId, $this->preloaded) ? $this->preloaded[$executionId] : $this->store->get($executionId);
    }

    /**
     * @param list<string> $jobIds
     *
     * @return array<string, list<Execution>> by job id, newest first
     */
    public function recentOfEach(array $jobIds, int $limit): array
    {
        if ($this->store instanceof ExecutionBatchInterface) {
            return $this->store->recentOfEach($jobIds, $limit);
        }
        $recent = [];
        foreach ($jobIds as $jobId) {
            $recent[$jobId] = $this->store->recent($jobId, $limit);
        }

        return $recent;
    }

    public function reset(): void
    {
        $this->preloaded = [];
    }
}
