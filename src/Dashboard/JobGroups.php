<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Headway\Job\JobSource;

/**
 * The jobs screen in groups, by where a job comes from: the jobs created in Headway first, then the ones
 * declared in the code, then the products' maintenance, one group per product. Maintenance is folded unless
 * one of its jobs needs someone.
 *
 * @phpstan-import-type JobRow from Board
 * @phpstan-import-type Product from SuiteLinks
 *
 * @phpstan-type JobGroup array{source: string, product: Product|null, rows: list<JobRow>, attention: int, open: bool}
 */
final readonly class JobGroups
{
    private const array ORDER = [JobSource::Screens, JobSource::Code, JobSource::Product];

    public function __construct(
        private SuiteLinks $links,
    ) {
    }

    /**
     * @param list<JobRow> $rows already in the screen's order
     *
     * @return list<JobGroup>
     */
    public function of(array $rows): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            $source = $row['job']->source;
            $key = JobSource::Product === $source ? $source->value.':'.self::productId($row['job']->id) : $source->value;
            $buckets[$key][] = $row;
        }

        $groups = [];
        foreach (self::ORDER as $source) {
            $keys = array_filter(array_keys($buckets), static fn (string $key): bool => $key === $source->value || str_starts_with($key, $source->value.':'));
            sort($keys);
            foreach ($keys as $key) {
                $groupRows = $buckets[$key];
                $attention = max(array_map(static fn (array $row): int => $row['attention'], $groupRows));
                $product = JobSource::Product === $source ? $this->links->product(substr($key, \strlen($source->value) + 1)) : null;
                $groups[] = [
                    'source' => $source->value,
                    'product' => $product,
                    'rows' => $groupRows,
                    'attention' => $attention,
                    'open' => JobSource::Product !== $source || $attention > 0,
                ];
            }
        }

        return $groups;
    }

    /** The product a maintenance job belongs to: "task:fluxx.prune_runs" is Fluxx's, the rest Headway's own. */
    private static function productId(string $jobId): string
    {
        if (str_starts_with($jobId, 'task:')) {
            $product = strstr(substr($jobId, 5), '.', true);
            if (false !== $product && '' !== $product) {
                return $product;
            }
        }

        return 'headway';
    }
}
