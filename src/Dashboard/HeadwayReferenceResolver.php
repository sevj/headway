<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Headway\Dashboard\Suite\HeadwayLinks;
use Headway\Execution\ExecutionReader;
use Headway\Job\JobCatalog;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Contracts\Reference\ResolvedReference;
use Switchyard\Kit\Reference\ReferencePreloaderInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Turns "headway:execution:{id}" and "headway:job:{id}" into links, so a Fluxx run started by Headway links
 * back to the execution that started it.
 *
 * @internal
 */
final readonly class HeadwayReferenceResolver implements ObjectReferenceResolverInterface, ReferencePreloaderInterface
{
    public function __construct(
        private ExecutionReader $executions,
        private JobCatalog $catalog,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function preload(array $references): void
    {
        $this->executions->preload(HeadwayLinks::executionIds($references));
    }

    public function resolve(ObjectReference $reference): ?ResolvedReference
    {
        if ('headway' !== $reference->product) {
            return null;
        }

        if ('execution' === $reference->type) {
            $execution = $this->executions->get($reference->id);
            if (null === $execution) {
                return null;
            }
            $label = $this->catalog->find($execution->jobId)->label ?? $execution->jobId;
            $at = $execution->scheduledAt->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i');

            return new ResolvedReference($reference, $this->urls->generate('headway_execution', ['id' => $execution->id]), \sprintf('Headway · %s · %s', $label, $at));
        }

        if ('job' === $reference->type && null !== $job = $this->catalog->find($reference->id)) {
            return new ResolvedReference($reference, $this->urls->generate('headway_job', ['id' => $job->id]), 'Headway · '.$job->label);
        }

        return null;
    }
}
