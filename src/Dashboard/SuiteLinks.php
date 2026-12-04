<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Headway\Execution\Execution;
use Headway\Execution\TargetJob;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Job\Job;
use Headway\Schedule\HeadwaySchedule;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Reference\ReferencePreload;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Which other product of the suite a job belongs to, with its name and mark, and links to what a run
 * started there.
 *
 * @internal
 *
 * @phpstan-type Product array{id: string, name: string, mark: ?string, markup: bool, url: ?string}
 */
final class SuiteLinks
{
    /** The kit's default order of the suite's products. */
    private const array SUITE_ORDER = ['tollbooth', 'fluxx', 'signalbox', 'headway', 'flagman'];

    /**
     * @var array<string, Product|null>
     */
    private array $products = [];

    /**
     * @var array<string, string|null>|null
     */
    private ?array $targetProducts = null;

    /**
     * @param iterable<ProductInterface>                 $installed
     * @param iterable<ObjectReferenceResolverInterface> $resolvers
     * @param array<string, string>                      $configTargets the targets headway.schedule names, keyed by job name
     */
    public function __construct(
        private readonly iterable $installed,
        private readonly iterable $resolvers,
        private readonly TargetJobStoreInterface $targetJobs,
        private readonly UrlGeneratorInterface $urls,
        private readonly array $configTargets = [],
    ) {
    }

    /**
     * @return Product|null
     */
    public function productOf(Job $job): ?array
    {
        return $this->productOfJobId($job->id);
    }

    /**
     * @return Product|null
     */
    public function productOfJobId(string $jobId): ?array
    {
        $id = match (true) {
            str_starts_with($jobId, 'task:') => strstr(substr($jobId, 5), '.', true) ?: null,
            str_starts_with($jobId, HeadwaySchedule::CONFIG_PREFIX) => strstr($this->configTargets[substr($jobId, \strlen(HeadwaySchedule::CONFIG_PREFIX))] ?? '', '.', true) ?: null,
            str_starts_with($jobId, TargetJob::ID_PREFIX) => $this->targetProduct(substr($jobId, \strlen(TargetJob::ID_PREFIX))),
            default => null,
        };

        $product = null === $id || 'headway' === $id ? null : $this->product($id);

        return null === $product || null === $product['url'] ? null : $product;
    }

    /**
     * Has the products read together the objects a list of executions names (what each started, the run whose
     * failure its note tells), before the page resolves them one by one.
     *
     * @param list<Execution> $executions
     */
    public function preload(array $executions): void
    {
        $references = [];
        foreach ($executions as $execution) {
            array_push($references, $execution->startedRef, explode('|', $execution->note ?? '', 2)[1] ?? null);
        }
        ReferencePreload::into($this->resolvers, $references);
    }

    /**
     * @return array{label: string, url: ?string, product: Product|null}|null
     */
    public function resolve(?string $reference): ?array
    {
        if (null === $reference) {
            return null;
        }
        try {
            $parsed = ObjectReference::fromString($reference);
        } catch (\InvalidArgumentException) {
            return ['label' => $reference, 'url' => null, 'product' => null];
        }

        foreach ($this->resolvers as $resolver) {
            if (null !== $resolved = $resolver->resolve($parsed)) {
                return ['label' => self::label($parsed, $resolved->label), 'url' => $resolved->url, 'product' => $this->product($parsed->product)];
            }
        }

        return ['label' => $parsed->type.' '.$parsed->id, 'url' => null, 'product' => $this->product($parsed->product)];
    }

    /**
     * @return Product|null
     */
    public function product(string $id): ?array
    {
        if (\array_key_exists($id, $this->products)) {
            return $this->products[$id];
        }

        foreach ($this->installed as $product) {
            if ($product->id() === $id) {
                $mark = $product->mark();

                return $this->products[$id] = ['id' => $id, 'name' => $product->name(), 'mark' => $mark, 'markup' => str_starts_with($mark, '<'), 'url' => $this->urls->generate($product->homeRoute())];
            }
        }

        return $this->products[$id] = ['id' => $id, 'name' => $id, 'mark' => null, 'markup' => false, 'url' => null];
    }

    /**
     * Where a product comes in the suite's order (switchyard.products_order of the kit, tollbooth first), for
     * the screens that list products; a product the order does not name comes after, in install order.
     */
    public function rank(string $id): int
    {
        $known = array_search($id, self::SUITE_ORDER, true);
        if (false !== $known) {
            return $known;
        }

        $index = 0;
        foreach ($this->installed as $product) {
            if ($product->id() === $id) {
                return \count(self::SUITE_ORDER) + $index;
            }
            ++$index;
        }

        return \count(self::SUITE_ORDER) + $index;
    }

    private function targetProduct(string $name): ?string
    {
        if (null === $this->targetProducts) {
            $this->targetProducts = [];
            foreach ($this->targetJobs->targetJobs() as $job) {
                $this->targetProducts[$job->name] = strstr($job->targetId, '.', true) ?: null;
            }
        }

        return $this->targetProducts[$name] ?? null;
    }

    /**
     * A resolver's label without the product's name (and the object's type) in front, since its mark is drawn
     * next to it: "fluxx run 412 · orders_import" → "412 · orders_import". The label as given when nothing is left.
     */
    private static function label(ObjectReference $reference, string $label): string
    {
        $stripped = preg_replace('/^'.preg_quote($reference->product, '/').'\s*(·\s*)?('.preg_quote($reference->type, '/').'\s+)?/iu', '', $label) ?? $label;

        return '' === trim($stripped) ? $label : $stripped;
    }
}
