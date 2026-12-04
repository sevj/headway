<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Health\HealthCheck;
use Headway\Health\HealthChecks;
use Switchyard\Kit\Health\HealthCheck as SuiteCheck;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthStatus;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Headway's checks in its block of the suite's general page and in its "needs attention" list. A check about
 * runs or jobs leads to the screen that lists them.
 *
 * @internal
 */
final class HeadwayHealth implements HealthCheckProviderInterface, ResetInterface
{
    /** @var list<SuiteCheck>|null the suite's report and its alert signals both ask for them */
    private ?array $gathered = null;

    public function __construct(
        private readonly HealthChecks $checks,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'headway';
    }

    public function checks(): iterable
    {
        return $this->gathered ??= iterator_to_array($this->gather(), false);
    }

    public function reset(): void
    {
        $this->gathered = null;
    }

    /**
     * @return iterable<SuiteCheck>
     */
    private function gather(): iterable
    {
        foreach ($this->checks->all() as $check) {
            yield new SuiteCheck(
                'headway.'.$check->id,
                $this->translator->trans('health.check.'.$check->id, [], 'headway'),
                match ($check->status) {
                    HealthCheck::CRITICAL => HealthStatus::Critical,
                    HealthCheck::WARNING => HealthStatus::Warning,
                    HealthCheck::INFO => HealthStatus::Info,
                    default => HealthStatus::Ok,
                },
                '' === $check->message ? $check->detail : $this->translator->trans($check->message, $check->params, 'headway'),
                match ($check->id) {
                    'failed', 'missed' => $this->urls->generate('headway_executions', ['status' => $check->id]),
                    'paused' => $this->urls->generate('headway_jobs'),
                    default => null,
                },
            );
        }
    }
}
