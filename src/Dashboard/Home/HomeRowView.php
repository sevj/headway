<?php

declare(strict_types=1);

namespace Headway\Dashboard\Home;

/**
 * One line of the home page's "Right now" list: a run going on or the last that ended, opened by its whole row.
 *
 * @internal
 */
final readonly class HomeRowView
{
    public function __construct(
        private string $name,
        private string $what,
        private ?\DateTimeImmutable $at,
        private string $url,
        private string $tone,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function what(): string
    {
        return $this->what;
    }

    public function at(): ?\DateTimeImmutable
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
