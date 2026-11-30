<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Dashboard\Board;
use Switchyard\Kit\Health\HealthFact;
use Switchyard\Kit\Health\ProductHealthDetailsProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What Headway's block of the suite's general page shows next to its checks: the next launch in its head, and
 * how many jobs it plans and how many are paused. Headway has no HTTP probe.
 *
 * @internal
 */
final readonly class HeadwayHealthDetails implements ProductHealthDetailsProviderInterface
{
    public function __construct(
        private Board $board,
        private TranslatorInterface $translator,
    ) {
    }

    public function product(): string
    {
        return 'headway';
    }

    public function headline(): array
    {
        $next = null;
        foreach ($this->board->jobs() as $row) {
            if (!$row['paused'] && null !== $row['next'] && (null === $next || $row['next'] < $next)) {
                $next = $row['next'];
            }
        }

        return null === $next ? [$this->trans('health.headline.nothing_planned')] : [$this->trans('health.headline.next', ['%time%' => $next->format('H:i')])];
    }

    public function facts(): array
    {
        $rows = $this->board->jobs();

        return [
            new HealthFact($this->trans('health.fact.jobs'), (string) \count($rows)),
            new HealthFact($this->trans('health.fact.paused'), (string) \count(array_filter($rows, static fn (array $row): bool => $row['paused']))),
        ];
    }

    public function probes(): array
    {
        return [];
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'headway');
    }
}
