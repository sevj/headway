<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Dashboard\Access;
use Headway\Dashboard\Board;
use Headway\Dashboard\ScheduleWords;
use Headway\Execution\ExecutionStatus;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Search\SearchProviderInterface;
use Switchyard\Kit\Search\SearchQuery;
use Switchyard\Kit\Search\SearchResult;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Jobs in the suite's search (Ctrl K), by name, command, service or target.
 *
 * @internal
 */
final readonly class HeadwaySearch implements SearchProviderInterface
{
    public function __construct(
        private Board $board,
        private Access $access,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'headway';
    }

    public function search(SearchQuery $query): iterable
    {
        $text = mb_strtolower(trim($query->text));
        if ('' === $text || !$this->access->can(Access::VIEW)) {
            return;
        }

        $found = 0;
        foreach ($this->board->jobs() as $row) {
            if ($found >= $query->limit || $query->expired()) {
                return;
            }
            $job = $row['job'];
            if (!str_contains(mb_strtolower($job->label.' '.$job->id), $text)) {
                continue;
            }
            ++$found;
            $words = ScheduleWords::of($job->trigger);

            yield new SearchResult(
                $this->translator->trans('search.jobs', [], 'headway'),
                $job->label,
                $this->urls->generate('headway_job', ['id' => $job->id]),
                $this->translator->trans($words['key'], $words['params'], 'headway'),
                match ($row['last']?->status) {
                    ExecutionStatus::Failed => Tone::Bad,
                    ExecutionStatus::Missed, ExecutionStatus::TooLong => Tone::Warning,
                    ExecutionStatus::Running => Tone::Running,
                    ExecutionStatus::Succeeded => Tone::Ok,
                    default => $row['paused'] ? Tone::Off : Tone::Neutral,
                },
            );
        }
    }
}
