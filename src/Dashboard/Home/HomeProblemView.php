<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

/**
 * One thing the home page lists to handle: a job whose last run failed (bad), one whose last run did not start or
 * runs past its maximum duration (warning), or a critical check (bad).
 *
 * @internal
 */
final readonly class HomeProblemView
{
    public function __construct(
        private string $label,
        private ?string $detail,
        private \DateTimeImmutable $at,
        private string $url,
        private string $tone = 'bad',
    ) {
    }

    public function label(): string
    {
        return $this->label;
    }

    public function detail(): ?string
    {
        return $this->detail;
    }

    public function at(): \DateTimeImmutable
    {
        return $this->at;
    }

    public function url(): string
    {
        return $this->url;
    }

    public function tone(): string
    {
        return $this->tone;
    }
}
