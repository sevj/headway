<?php

declare(strict_types=1);

namespace Headway\Health;

final readonly class HealthCheck
{
    public const string OK = 'ok';
    public const string INFO = 'info';
    public const string WARNING = 'warning';
    public const string CRITICAL = 'critical';

    /**
     * @param string                    $detail  in English, for the console and monitoring tools
     * @param string                    $message translation key of the detail in the "headway" domain ("health.detail.*")
     * @param array<string, string|int> $params  parameters of that translation
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $status,
        public string $detail,
        public string $message = '',
        public array $params = [],
    ) {
    }
}
