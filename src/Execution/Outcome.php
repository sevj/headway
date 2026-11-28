<?php

declare(strict_types=1);

namespace Headway\Execution;

final readonly class Outcome
{
    public function __construct(
        public bool $succeeded,
        public ?int $exitCode = null,
        public ?string $output = null,
        public ?string $errorClass = null,
        public ?string $errorMessage = null,
        public ?string $started = null,
        public ?string $note = null,
    ) {
    }

    public static function started(string $reference): self
    {
        return new self(true, started: $reference);
    }

    public static function failure(\Throwable $error, ?int $exitCode = null, ?string $output = null): self
    {
        return new self(false, $exitCode, $output, $error::class, $error->getMessage());
    }
}
