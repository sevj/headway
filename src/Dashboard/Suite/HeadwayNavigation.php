<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Dashboard\Board;
use Headway\Health\HealthCheck;
use Headway\Health\HealthChecks;
use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Navigation\NavItem;
use Switchyard\Kit\Navigation\NavSection;
use Switchyard\Kit\Navigation\Tone;

/**
 * @internal
 */
final readonly class HeadwayNavigation implements NavigationProviderInterface
{
    public function __construct(
        private Board $board,
        private HealthChecks $health,
    ) {
    }

    public function product(): string
    {
        return 'headway';
    }

    public function sections(): array
    {
        $figures = $this->board->figures();
        $problems = $figures['failed'] + $figures['missed'];
        $warnings = \count(array_filter($this->health->all(), static fn (HealthCheck $check): bool => \in_array($check->status, [HealthCheck::WARNING, HealthCheck::CRITICAL], true)));
        $critical = [] !== array_filter($this->health->all(), static fn (HealthCheck $check): bool => HealthCheck::CRITICAL === $check->status);

        return [
            new NavSection([
                new NavItem('nav.home', 'headway_home', icon: 'grid', domain: 'headway', active: static fn (string $route): bool => \in_array($route, ['headway_home', 'headway_today'], true)),
                new NavItem('nav.jobs', 'headway_jobs', icon: 'clock', domain: 'headway', active: static fn (string $route): bool => str_starts_with($route, 'headway_job')),
                new NavItem('nav.executions', 'headway_executions', icon: 'list', domain: 'headway', active: static fn (string $route): bool => str_starts_with($route, 'headway_execution'), counter: $problems > 0 ? $problems : null, counterTone: Tone::Bad),
            ]),
            new NavSection([
                new NavItem('nav.health', 'headway_health', icon: 'pulse', domain: 'headway', counter: $warnings > 0 ? $warnings : null, counterTone: $critical ? Tone::Bad : Tone::Warning),
            ]),
        ];
    }
}
