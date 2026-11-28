<?php

declare(strict_types=1);

namespace Headway\Execution;

use Headway\Job\Policies;

/**
 * A job created from the screens or the console on a schedulable target.
 */
final readonly class TargetJob
{
    public const string ID_PREFIX = 'screen:';

    /**
     * @param array<string, string|int|bool|null> $parameters
     */
    public function __construct(
        public string $name,
        public string $targetId,
        public string $schedule,
        public array $parameters = [],
        public Policies $policies = new Policies(),
        public ?string $timezone = null,
        public string $createdBy = 'unknown',
        public ?\DateTimeImmutable $createdAt = null,
    ) {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_.-]{0,99}$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('A job name is lower-case letters, digits, "_", "." and "-", "%s" given.', $name));
        }
    }

    public function jobId(): string
    {
        return self::ID_PREFIX.$this->name;
    }
}
