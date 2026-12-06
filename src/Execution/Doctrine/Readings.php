<?php

declare(strict_types=1);

namespace Headway\Execution\Doctrine;

/**
 * What the store read for one request: the suite's health and a dashboard often ask the same things (the
 * counts of the last day, the paused jobs, the heartbeats). A write forgets it, and so do a few seconds,
 * for the workers that live long and read what another process writes.
 *
 * @internal
 */
final class Readings
{
    private const int MAX_AGE = 5;

    /** @var array<string, mixed> */
    private array $values = [];

    private int $readAt = 0;

    /**
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    public function get(string $key, \Closure $read): mixed
    {
        if (time() - $this->readAt > self::MAX_AGE) {
            $this->values = [];
            $this->readAt = time();
        }
        if (!\array_key_exists($key, $this->values)) {
            $this->values[$key] = $read();
        }

        /** @var T */
        return $this->values[$key];
    }

    public function forget(): void
    {
        $this->values = [];
    }
}
