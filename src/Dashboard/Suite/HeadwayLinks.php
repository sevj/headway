<?php

declare(strict_types=1);

namespace Headway\Dashboard\Suite;

use Headway\Execution\ExecutionReader;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\TargetJob;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Job\HostCommandTargets;
use Headway\Job\JobCatalog;
use Headway\Schedule\HeadwaySchedule;
use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;
use Switchyard\Contracts\Link\LinkActivityProviderInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Link\LinkCauseResolverInterface;
use Switchyard\Kit\Link\LinkOriginProviderInterface;
use Switchyard\Kit\Reference\ReferencePreloaderInterface;

/**
 * Headway's links (links.md, section 3): each job schedules its target. A job on a Fluxx workflow
 * ("config:…" from headway.schedule, "screen:…" from the screens) schedules "fluxx:workflow:<code>"; a product's
 * task ("task:<product>.<task>") schedules that product's maintenance; a job on one of the host's commands has
 * no target of its own, and a #[Link] on the command starts from it. What it saw: the executions of each job.
 * A run recorded as a cause ("headway:execution:<id>") counts for its job.
 *
 * @internal
 */
final readonly class HeadwayLinks implements LinkProviderInterface, LinkActivityProviderInterface, LinkOriginProviderInterface, LinkCauseResolverInterface, ReferencePreloaderInterface
{
    public const string PRODUCT = 'headway';

    private const array FAILED = [ExecutionStatus::Failed, ExecutionStatus::Missed, ExecutionStatus::TooLong];

    /**
     * @param array<string, string> $configTargets the targets headway.schedule names, by job name
     */
    public function __construct(
        private JobCatalog $catalog,
        private TargetJobStoreInterface $targetJobs,
        private HostCommandTargets $commands,
        private ExecutionStoreInterface $executions,
        private ExecutionReader $reader,
        private array $configTargets = [],
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function links(): iterable
    {
        foreach ($this->jobTargets() as $jobId => $target) {
            $end = self::target($target);
            if (null !== $end) {
                yield new Link(self::job($jobId), $end, LinkKind::Schedules, self::PRODUCT);
            }
        }
    }

    public function activity(\DateTimeImmutable $since): iterable
    {
        $targets = $this->jobTargets();
        $seen = [];
        foreach ($this->executions->between($since, new \DateTimeImmutable('+1 minute')) as $execution) {
            $end = null === ($targets[$execution->jobId] ?? null) ? null : self::target($targets[$execution->jobId]);
            if (null === $end || \in_array($execution->status, [ExecutionStatus::Scheduled, ExecutionStatus::Running, ExecutionStatus::Cancelled, ExecutionStatus::SkippedOverlap], true)) {
                continue;
            }
            $at = $execution->finishedAt ?? $execution->scheduledAt;
            $failed = \in_array($execution->status, self::FAILED, true);
            $entry = $seen[$execution->jobId] ?? ['end' => $end, 'count' => 0, 'failed' => 0, 'last' => null, 'lastFailed' => null];
            ++$entry['count'];
            $entry['last'] = max($entry['last'], $at);
            if ($failed) {
                ++$entry['failed'];
                $entry['lastFailed'] = max($entry['lastFailed'], $at);
            }
            $seen[$execution->jobId] = $entry;
        }

        foreach ($seen as $jobId => $entry) {
            yield new LinkActivity(new Link(self::job($jobId), $entry['end'], LinkKind::Schedules, self::PRODUCT), $entry['count'], $entry['failed'], $entry['last'], $entry['lastFailed']);
        }
    }

    public function origins(string $class): iterable
    {
        $commandTargets = $this->commands->targetsOf($class);
        if ([] === $commandTargets) {
            return;
        }
        foreach ($this->jobTargets() as $jobId => $target) {
            if (\in_array($target, $commandTargets, true)) {
                yield self::job($jobId);
            }
        }
    }

    public function preload(array $references): void
    {
        $this->reader->preload(self::executionIds($references));
    }

    /**
     * @param list<ObjectReference> $references
     *
     * @return list<string> the ids of the Headway executions among them
     */
    public static function executionIds(array $references): array
    {
        return array_values(array_map(
            static fn (ObjectReference $reference): string => $reference->id,
            array_filter($references, static fn (ObjectReference $reference): bool => self::PRODUCT === $reference->product && 'execution' === $reference->type),
        ));
    }

    public function origin(ObjectReference $cause): ?LinkEnd
    {
        if (self::PRODUCT !== $cause->product || 'execution' !== $cause->type) {
            return null;
        }
        try {
            $execution = $this->reader->get($cause->id);
        } catch (\Throwable $exception) {
            $this->logger?->warning('Headway could not read the execution {id}: {message}', ['id' => $cause->id, 'message' => $exception->getMessage()]);

            return null;
        }

        return null === $execution ? null : self::job($execution->jobId);
    }

    public static function job(string $jobId): LinkEnd
    {
        return LinkEnd::fromString('headway:job:'.$jobId);
    }

    /**
     * What each job runs, by job id: a target id ("fluxx.workflow.catalog_sync", "app.command.demo:shipments") or,
     * for a product's task, "task:<product>".
     *
     * @return array<string, string>
     */
    private function jobTargets(): array
    {
        $targets = [];
        /** @var array<string, string>|null $created */
        $created = null;
        foreach ($this->catalog->jobs() as $job) {
            $id = $job->id;
            $target = match (true) {
                str_starts_with($id, 'task:') => 'task:'.(strstr(substr($id, 5), '.', true) ?: ''),
                str_starts_with($id, HeadwaySchedule::CONFIG_PREFIX) => $this->configTargets[substr($id, \strlen(HeadwaySchedule::CONFIG_PREFIX))] ?? null,
                str_starts_with($id, TargetJob::ID_PREFIX) => ($created ??= $this->createdTargets())[substr($id, \strlen(TargetJob::ID_PREFIX))] ?? null,
                default => null,
            };
            if (null !== $target) {
                $targets[$id] = $target;
            }
        }

        return $targets;
    }

    /**
     * @return array<string, string> the target of each job created in the screens, by job name
     */
    private function createdTargets(): array
    {
        $targets = [];
        foreach ($this->targetJobs->targetJobs() as $job) {
            $targets[$job->name] = $job->targetId;
        }

        return $targets;
    }

    /**
     * The end a job's target is drawn as: a Fluxx workflow, or the maintenance of another product; none for the
     * host's commands (their #[Link] start from the job) and Headway's own tasks.
     */
    private static function target(string $target): ?LinkEnd
    {
        if (str_starts_with($target, 'task:')) {
            $product = substr($target, 5);

            return '' === $product || self::PRODUCT === $product ? null : LinkEnd::product($product);
        }
        if (1 === preg_match('/^fluxx\.workflow\.(.+)$/', $target, $match)) {
            return LinkEnd::fromString('fluxx:workflow:'.$match[1]);
        }

        return null;
    }
}
