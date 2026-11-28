<?php

declare(strict_types=1);

namespace Headway\Health;

final readonly class HealthCheck
{
    public const string OK = 'ok';
    public const string INFO = 'info';
    public const string WARNING = 'warning';
    public const string CRITICAL = 'critical';

    public function __construct(
        public string $id,
        public string $label,
        public string $status,
        public string $detail,
    ) {
    }
}
