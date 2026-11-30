<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

/**
 * One thing the home page names when Headway is not fine: a job whose last run failed, or a critical check.
 *
 * @internal
 */
final readonly class HomeProblemView
{
    /**
     * @param string $url    the page of this one thing
     * @param string $screen the screen that lists all the things of its kind
     */
    public function __construct(
        private string $label,
        private ?string $detail,
        private \DateTimeImmutable $at,
        private string $url,
        private string $screen,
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

    public function screen(): string
    {
        return $this->screen;
    }
}
