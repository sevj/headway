<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Execution\SignallingExecutionStore;
use Headway\Job\Job;
use Headway\Job\JobCatalog;
use Switchyard\Contracts\Signal\AlertAttribute;
use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;

/**
 * What Headway can alert on: a run that failed, did not start, or runs too long, by job. The scheduler that stops
 * ticking is a health check, which alerts through the suite's health. Registered only with switchyard-contracts.
 *
 * @internal
 */
final readonly class HeadwayAlertTypes implements AlertTypeProviderInterface
{
    public const string JOB_FAILED = SignallingExecutionStore::FAILED;
    public const string JOB_MISSED = SignallingExecutionStore::MISSED;
    public const string JOB_TOO_LONG = SignallingExecutionStore::TOO_LONG;

    public function __construct(private JobCatalog $catalog)
    {
    }

    public function alertTypes(): array
    {
        $jobs = [new AlertAttribute('job', 'alert.attribute.job', array_map(static fn (Job $job): string => $job->id, $this->catalog->jobs()))];

        return [
            new AlertType(self::JOB_FAILED, SignalKind::Event, 'alert.job_failed', 'headway', $jobs, suggestedSeverity: Severity::Warning),
            new AlertType(self::JOB_MISSED, SignalKind::Event, 'alert.job_missed', 'headway', $jobs, suggestedSeverity: Severity::Warning),
            new AlertType(self::JOB_TOO_LONG, SignalKind::Event, 'alert.job_too_long', 'headway', $jobs, suggestedSeverity: Severity::Info),
        ];
    }
}
