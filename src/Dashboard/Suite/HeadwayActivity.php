<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Dashboard\Board;
use Headway\Execution\Execution;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\Trigger;
use Headway\Job\JobCatalog;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Activity\ActivityEntry;
use Switchyard\Kit\Activity\ActivityProviderInterface;
use Switchyard\Kit\Navigation\Tone;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What happened in Headway worth showing in the suite's activity: failed, missed and too long runs, and the
 * runs an operator started.
 *
 * @internal
 */
final readonly class HeadwayActivity implements ActivityProviderInterface
{
    public function __construct(
        private Board $board,
        private JobCatalog $catalog,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'headway';
    }

    public function recent(int $limit): iterable
    {
        $labels = [];
        foreach ($this->catalog->jobs() as $job) {
            $labels[$job->id] = $job->label;
        }

        $found = 0;
        foreach ($this->board->executions(null, null, true, 7) as $execution) {
            if ($found >= $limit) {
                return;
            }
            $kind = $this->kind($execution);
            if (null === $kind) {
                continue;
            }
            ++$found;

            yield new ActivityEntry(
                $execution->finishedAt ?? $execution->startedAt ?? $execution->scheduledAt,
                $this->translator->trans('activity.'.$kind, ['%job%' => $labels[$execution->jobId] ?? $execution->jobId, '%count%' => max(1, $execution->missedCount)], 'headway'),
                match ($kind) {
                    'failed' => Tone::Bad,
                    'missed', 'too_long' => Tone::Warning,
                    default => Tone::Running,
                },
                $this->urls->generate('headway_execution', ['id' => $execution->id]),
                $execution->operator,
                // The execution is the line's subject: what it started (a Fluxx run) shows its own line.
                new ObjectReference('headway', 'execution', $execution->id),
            );
        }
    }

    private function kind(Execution $execution): ?string
    {
        return match (true) {
            ExecutionStatus::Failed === $execution->status => 'failed',
            ExecutionStatus::Missed === $execution->status => 'missed',
            ExecutionStatus::TooLong === $execution->status || $execution->overran => 'too_long',
            Trigger::Manual === $execution->trigger => 'manual',
            default => null,
        };
    }
}
