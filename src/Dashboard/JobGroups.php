<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Headway\Job\JobSource;

/**
 * The jobs screen in groups. First by where a job comes from: created in Headway, declared in the code or
 * the configuration, then the products' maintenance. Then, inside each, by the product the job works on:
 * the product it launches (a Fluxx workflow), the product whose maintenance it is, or the application itself
 * (one of its commands). Maintenance is folded unless one of its jobs needs someone.
 *
 * @phpstan-import-type JobRow from Board
 * @phpstan-import-type Product from SuiteLinks
 *
 * @phpstan-type JobGroup array{source: string, product: Product|null, rows: list<JobRow>, attention: int, open: bool}
 */
final readonly class JobGroups
{
    private const array ORDER = [JobSource::Screens, JobSource::Code, JobSource::Product];

    /** The key of the jobs that run the application's own code, after the products. */
    private const string APPLICATION = '~app';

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
        /** @var array<string, array<string, list<JobRow>>> $buckets */
        $buckets = [];
        foreach ($rows as $row) {
            $buckets[$row['job']->source->value][$this->productKey($row)][] = $row;
        }

        $groups = [];
        foreach (self::ORDER as $source) {
            $byProduct = $buckets[$source->value] ?? [];
            uksort($byProduct, fn (string $a, string $b): int => $this->rank($a) <=> $this->rank($b) ?: strcmp($a, $b));
            foreach ($byProduct as $key => $groupRows) {
                $attention = max(0, ...array_map(static fn (array $row): int => $row['attention'], $groupRows));
                $groups[] = [
                    'source' => $source->value,
                    'product' => self::APPLICATION === $key ? null : $this->links->product($key),
                    'rows' => $groupRows,
                    'attention' => $attention,
                    'open' => JobSource::Product !== $source || $attention > 0,
                ];
            }
        }

        return $groups;
    }

    /**
     * @param JobRow $row
     */
    private function productKey(array $row): string
    {
        $id = $row['job']->id;
        if (JobSource::Product === $row['job']->source) {
            // "task:fluxx.prune_runs" is Fluxx's maintenance; Headway's own tasks are "command:headway:…".
            $product = str_starts_with($id, 'task:') ? strstr(substr($id, 5), '.', true) : false;

            return false === $product || '' === $product ? 'headway' : $product;
        }

        return $this->links->productOfJobId($id)['id'] ?? self::APPLICATION;
    }

    /** The suite's order of the installed products, then the application. */
    private function rank(string $key): int
    {
        return self::APPLICATION === $key ? \PHP_INT_MAX : $this->links->rank($key);
    }
}
