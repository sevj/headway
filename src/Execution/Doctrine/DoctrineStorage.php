<?php

declare(strict_types=1);

namespace Headway\Execution\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Headway\Execution\Execution;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\Note;
use Headway\Execution\Outcome;
use Headway\Execution\TargetJob;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Execution\Trigger;
use Headway\Job\MissedRunPolicy;
use Headway\Job\OverlapPolicy;
use Headway\Job\Policies;
use Headway\Job\PolicySourceInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineStorage implements ExecutionStoreInterface, JobStateStoreInterface, TargetJobStoreInterface, PolicySourceInterface
{
    private const string FORMAT = 'Y-m-d H:i:s';

    private string $executions;
    private string $overrides;
    private string $heartbeats;
    private string $jobs;
    private \DateTimeZone $utc;

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock = new NativeClock(),
        string $tablePrefix = 'headway_',
    ) {
        $this->executions = $tablePrefix.'execution';
        $this->overrides = $tablePrefix.'override';
        $this->heartbeats = $tablePrefix.'heartbeat';
        $this->jobs = $tablePrefix.'job';
        $this->utc = new \DateTimeZone('UTC');
    }

    public function enqueue(string $jobId, string $schedule, Trigger $trigger, \DateTimeImmutable $scheduledAt, ?string $operator = null, array $parameters = []): string
    {
        $id = (string) new Ulid();
        $this->connection->insert($this->executions, [
            'id' => $id,
            'job_id' => $jobId,
            'schedule_name' => $schedule,
            'trigger_type' => $trigger->value,
            'operator' => $operator,
            'status' => ExecutionStatus::Scheduled->value,
            'scheduled_at' => $this->time($scheduledAt),
            'enqueued_at' => $this->time($this->clock->now()),
            'parameters' => json_encode($parameters, \JSON_THROW_ON_ERROR | \JSON_FORCE_OBJECT),
        ]);

        return $id;
    }

    public function start(string $executionId, string $worker): bool
    {
        return 1 === $this->connection->update($this->executions, [
            'status' => ExecutionStatus::Running->value,
            'started_at' => $this->time($this->clock->now()),
            'worker' => mb_substr($worker, 0, 190),
            'note' => null,
        ], ['id' => $executionId, 'status' => ExecutionStatus::Scheduled->value])
            || 1 === $this->connection->update($this->executions, [
                'status' => ExecutionStatus::Running->value,
                'started_at' => $this->time($this->clock->now()),
                'worker' => mb_substr($worker, 0, 190),
                'note' => Note::STARTED_LATE,
            ], ['id' => $executionId, 'status' => ExecutionStatus::Missed->value, 'missed_count' => 0]);
    }

    public function finish(string $executionId, Outcome $outcome): void
    {
        $now = $this->clock->now();
        $started = $this->connection->fetchOne(\sprintf('SELECT started_at FROM %s WHERE id = ?', $this->executions), [$executionId]);
        $duration = \is_string($started) ? (int) round(((float) $now->format('U.u') - (float) $this->read($started)->format('U.u')) * 1000) : null;

        $this->connection->update($this->executions, [
            'status' => ($outcome->succeeded ? ExecutionStatus::Succeeded : ExecutionStatus::Failed)->value,
            'finished_at' => $this->time($now),
            'duration_ms' => $duration,
            'exit_code' => $outcome->exitCode,
            'output' => $outcome->output,
            'error_class' => null === $outcome->errorClass ? null : mb_substr($outcome->errorClass, 0, 255),
            'error_message' => $outcome->errorMessage,
            ...(null === $outcome->note ? [] : ['note' => $outcome->note]),
        ], ['id' => $executionId]);
    }

    public function skipOverlap(string $executionId, string $note): void
    {
        $this->connection->update($this->executions, [
            'status' => ExecutionStatus::SkippedOverlap->value,
            'finished_at' => $this->time($this->clock->now()),
            'note' => $note,
        ], ['id' => $executionId]);
    }

    public function cancel(string $executionId, string $note): void
    {
        $this->connection->update($this->executions, [
            'status' => ExecutionStatus::Cancelled->value,
            'finished_at' => $this->time($this->clock->now()),
            'note' => $note,
        ], ['id' => $executionId]);
    }

    public function cancelByOperator(string $executionId, string $operator): bool
    {
        $execution = $this->get($executionId);
        if (null === $execution || !$execution->isCancellable()) {
            return false;
        }

        return 1 === $this->connection->update($this->executions, [
            'status' => ExecutionStatus::Cancelled->value,
            'finished_at' => $this->time($this->clock->now()),
            'operator' => mb_substr($operator, 0, 190),
            'note' => Note::make(null === $execution->startedRef ? Note::CANCELLED_QUEUED : Note::CANCELLED_FOLLOWING, $operator),
        ], ['id' => $executionId, 'status' => $execution->status->value]);
    }

    public function attachStarted(string $executionId, string $reference): void
    {
        $this->connection->update($this->executions, ['started_ref' => mb_substr($reference, 0, 255)], ['id' => $executionId]);
    }

    public function followingStarted(): array
    {
        return array_map($this->hydrate(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE status IN (?, ?) AND started_ref IS NOT NULL ORDER BY started_at', $this->executions),
            [ExecutionStatus::Running->value, ExecutionStatus::TooLong->value],
        ));
    }

    public function saveTargetJob(TargetJob $job): void
    {
        $values = [
            'target_id' => $job->targetId,
            'schedule' => $job->schedule,
            'parameters' => json_encode($job->parameters, \JSON_THROW_ON_ERROR | \JSON_FORCE_OBJECT),
            'overlap' => $job->policies->overlap->value,
            'missed' => $job->policies->missed->value,
            'max_duration' => $job->policies->maxDuration,
            'timezone' => $job->timezone,
            'jitter' => $job->policies->jitter,
            'environments' => [] === $job->policies->environments ? null : implode(',', $job->policies->environments),
        ];
        $current = $this->connection->fetchAssociative(\sprintf('SELECT target_id, schedule, parameters, overlap, missed, max_duration, timezone, jitter, environments FROM %s WHERE name = ?', $this->jobs), [$job->name]);
        if (false !== $current && array_map($this->nullableString(...), $current) === array_map($this->nullableString(...), $values)) {
            return;
        }
        $values['updated_at'] = $this->time($this->clock->now());
        if (0 === $this->connection->update($this->jobs, $values, ['name' => $job->name])) {
            $this->connection->insert($this->jobs, ['name' => $job->name, 'created_by' => mb_substr($job->createdBy, 0, 190), 'created_at' => $this->time($this->clock->now()), ...$values]);
        }
    }

    public function deleteTargetJob(string $name): bool
    {
        return 1 === $this->connection->delete($this->jobs, ['name' => $name]);
    }

    public function targetJob(string $name): ?TargetJob
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE name = ?', $this->jobs), [$name]);

        return false === $row ? null : $this->hydrateTargetJob($row);
    }

    public function targetJobs(): array
    {
        return array_map($this->hydrateTargetJob(...), $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s ORDER BY name', $this->jobs)));
    }

    public function targetJobsVersion(): string
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT COUNT(*) AS n, MAX(updated_at) AS at FROM %s', $this->jobs)) ?: [];

        return $this->string($row['n'] ?? 0).'@'.$this->string($row['at'] ?? '');
    }

    public function policiesFor(string $jobId): ?Policies
    {
        if (!str_starts_with($jobId, TargetJob::ID_PREFIX)) {
            return null;
        }

        return $this->targetJob(substr($jobId, \strlen(TargetJob::ID_PREFIX)))?->policies;
    }

    public function recordMissed(string $jobId, string $schedule, \DateTimeImmutable $scheduledAt, ?\DateTimeImmutable $previousOccurrence, string $note): void
    {
        if (null !== $previousOccurrence) {
            $extended = $this->connection->executeStatement(
                \sprintf('UPDATE %s SET missed_count = missed_count + 1, missed_until = ? WHERE job_id = ? AND status = ? AND missed_until = ?', $this->executions),
                [$this->time($scheduledAt), $jobId, ExecutionStatus::Missed->value, $this->time($previousOccurrence)],
            );
            if ($extended > 0) {
                return;
            }
        }

        $this->connection->insert($this->executions, [
            'id' => (string) new Ulid(),
            'job_id' => $jobId,
            'schedule_name' => $schedule,
            'trigger_type' => Trigger::Schedule->value,
            'status' => ExecutionStatus::Missed->value,
            'scheduled_at' => $this->time($scheduledAt),
            'enqueued_at' => $this->time($this->clock->now()),
            'finished_at' => $this->time($this->clock->now()),
            'missed_count' => 1,
            'missed_until' => $this->time($scheduledAt),
            'parameters' => '{}',
            'note' => $note,
        ]);
    }

    public function get(string $executionId): ?Execution
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->executions), [$executionId]);

        return false === $row ? null : $this->hydrate($row);
    }

    public function lastOf(string $jobId): ?Execution
    {
        return $this->recent($jobId, 1)[0] ?? null;
    }

    public function recent(?string $jobId = null, int $limit = 50): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->executions)
            ->orderBy('scheduled_at', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->setMaxResults($limit);
        if (null !== $jobId) {
            $query->where('job_id = :job')->setParameter('job', $jobId);
        }

        return array_values(array_map($this->hydrate(...), $query->fetchAllAssociative()));
    }

    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return array_map($this->hydrate(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE scheduled_at >= ? AND scheduled_at < ? ORDER BY scheduled_at, id', $this->executions),
            [$this->time($from), $this->time($to)],
        ));
    }

    public function search(\DateTimeImmutable $since, ?ExecutionStatus $status = null, ?string $jobId = null, array $quietJobs = [], int $limit = 50, int $offset = 0): array
    {
        $query = $this->searchQuery($since, $status, $jobId, $quietJobs)
            ->select('*')
            ->orderBy('scheduled_at', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult(max(0, $offset));

        return array_values(array_map($this->hydrate(...), $query->fetchAllAssociative()));
    }

    public function count(\DateTimeImmutable $since, ?ExecutionStatus $status = null, ?string $jobId = null, array $quietJobs = []): int
    {
        $count = $this->searchQuery($since, $status, $jobId, $quietJobs)->select('COUNT(*)')->fetchOne();

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * @param list<string> $quietJobs
     */
    private function searchQuery(\DateTimeImmutable $since, ?ExecutionStatus $status, ?string $jobId, array $quietJobs): QueryBuilder
    {
        $query = $this->connection->createQueryBuilder()
            ->from($this->executions)
            ->where('scheduled_at >= :since')
            ->setParameter('since', $this->time($since));
        if (null !== $status) {
            $query->andWhere('status = :status')->setParameter('status', $status->value);
        }
        if (null !== $jobId) {
            $query->andWhere('job_id = :job')->setParameter('job', $jobId);
        }
        if ([] !== $quietJobs) {
            $query->andWhere('NOT (status = :succeeded AND job_id IN (:quiet))')
                ->setParameter('succeeded', ExecutionStatus::Succeeded->value)
                ->setParameter('quiet', $quietJobs, ArrayParameterType::STRING);
        }

        return $query;
    }

    public function queuedBefore(\DateTimeImmutable $before): array
    {
        return array_map($this->hydrate(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE status = ? AND enqueued_at < ? ORDER BY enqueued_at', $this->executions),
            [ExecutionStatus::Scheduled->value, $this->time($before)],
        ));
    }

    public function running(): array
    {
        return array_map($this->hydrate(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE status IN (?, ?) ORDER BY started_at', $this->executions),
            [ExecutionStatus::Running->value, ExecutionStatus::TooLong->value],
        ));
    }

    public function markMissed(string $executionId, string $note): void
    {
        $this->connection->update($this->executions, [
            'status' => ExecutionStatus::Missed->value,
            'note' => $note,
        ], ['id' => $executionId, 'status' => ExecutionStatus::Scheduled->value]);
    }

    public function markOverran(string $executionId): void
    {
        $this->connection->update($this->executions, [
            'status' => ExecutionStatus::TooLong->value,
            'overran' => true,
        ], ['id' => $executionId, 'status' => ExecutionStatus::Running->value], ['overran' => Types::BOOLEAN]);
    }

    public function countByStatus(\DateTimeImmutable $since): array
    {
        $counts = [];
        foreach ($this->connection->fetchAllKeyValue(
            \sprintf('SELECT status, COUNT(*) FROM %s WHERE scheduled_at >= ? GROUP BY status', $this->executions),
            [$this->time($since)],
        ) as $status => $count) {
            $counts[(string) $status] = (int) $this->string($count);
        }

        return $counts;
    }

    public function workerHosts(\DateTimeImmutable $since): array
    {
        $hosts = [];
        foreach ($this->connection->fetchFirstColumn(\sprintf('SELECT DISTINCT worker FROM %s WHERE started_at >= ? AND worker IS NOT NULL', $this->executions), [$this->time($since)]) as $worker) {
            $hosts[strstr($this->string($worker), ':', true) ?: $this->string($worker)] = true;
        }
        foreach ($this->heartbeats() as $beat) {
            if ($beat['at'] >= $since) {
                $hosts[strstr($beat['worker'], ':', true) ?: $beat['worker']] = true;
            }
        }
        $hosts = array_map(strval(...), array_keys($hosts));
        sort($hosts);

        return $hosts;
    }

    public function prune(\DateTimeImmutable $before, \DateTimeImmutable $failuresBefore): int
    {
        return (int) $this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE (status IN (?, ?, ?) AND scheduled_at < ?) OR (status IN (?, ?) AND scheduled_at < ?)', $this->executions),
            [
                ExecutionStatus::Succeeded->value, ExecutionStatus::SkippedOverlap->value, ExecutionStatus::Cancelled->value, $this->time($before),
                ExecutionStatus::Failed->value, ExecutionStatus::Missed->value, $this->time($failuresBefore),
            ],
        );
    }

    public function pause(string $jobId, string $by): void
    {
        $values = ['paused' => true, 'paused_at' => $this->time($this->clock->now()), 'paused_by' => mb_substr($by, 0, 190)];
        $types = ['paused' => Types::BOOLEAN];
        if (0 === $this->connection->update($this->overrides, $values, ['job_id' => $jobId], $types)) {
            $this->connection->insert($this->overrides, ['job_id' => $jobId, ...$values], $types);
        }
    }

    public function resume(string $jobId): void
    {
        $this->connection->update($this->overrides, ['paused' => false, 'paused_at' => null, 'paused_by' => null], ['job_id' => $jobId], ['paused' => Types::BOOLEAN]);
    }

    public function isPaused(string $jobId): bool
    {
        return (bool) $this->connection->fetchOne(\sprintf('SELECT paused FROM %s WHERE job_id = ?', $this->overrides), [$jobId]);
    }

    public function paused(): array
    {
        $paused = [];
        foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT job_id, paused_at, paused_by FROM %s WHERE paused = ?', $this->overrides), [true], [Types::BOOLEAN]) as $row) {
            $paused[$this->string($row['job_id'])] = ['paused_at' => $this->read($this->string($row['paused_at'])), 'paused_by' => $this->string($row['paused_by'])];
        }

        return $paused;
    }

    public function beat(string $schedule, string $worker): void
    {
        $values = ['beat_at' => $this->time($this->clock->now()), 'worker' => mb_substr($worker, 0, 190)];
        if (0 === $this->connection->update($this->heartbeats, $values, ['schedule_name' => $schedule])) {
            $this->connection->insert($this->heartbeats, ['schedule_name' => $schedule, ...$values]);
        }
    }

    public function heartbeats(): array
    {
        $beats = [];
        foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT schedule_name, beat_at, worker FROM %s', $this->heartbeats)) as $row) {
            $beats[$this->string($row['schedule_name'])] = ['at' => $this->read($this->string($row['beat_at'])), 'worker' => $this->string($row['worker'])];
        }

        return $beats;
    }

    public function schema(): Schema
    {
        $schema = new Schema();

        $executions = $schema->createTable($this->executions);
        $executions->addColumn('id', Types::STRING, ['length' => 26]);
        $executions->addColumn('job_id', Types::STRING, ['length' => 190]);
        $executions->addColumn('schedule_name', Types::STRING, ['length' => 64]);
        $executions->addColumn('trigger_type', Types::STRING, ['length' => 16]);
        $executions->addColumn('operator', Types::STRING, ['length' => 190, 'notnull' => false]);
        $executions->addColumn('status', Types::STRING, ['length' => 20]);
        $executions->addColumn('scheduled_at', Types::STRING, ['length' => 19]);
        $executions->addColumn('enqueued_at', Types::STRING, ['length' => 19]);
        $executions->addColumn('started_at', Types::STRING, ['length' => 19, 'notnull' => false]);
        $executions->addColumn('finished_at', Types::STRING, ['length' => 19, 'notnull' => false]);
        $executions->addColumn('duration_ms', Types::BIGINT, ['notnull' => false]);
        $executions->addColumn('worker', Types::STRING, ['length' => 190, 'notnull' => false]);
        $executions->addColumn('exit_code', Types::INTEGER, ['notnull' => false]);
        $executions->addColumn('output', Types::TEXT, ['notnull' => false]);
        $executions->addColumn('error_class', Types::STRING, ['length' => 255, 'notnull' => false]);
        $executions->addColumn('error_message', Types::TEXT, ['notnull' => false]);
        $executions->addColumn('overran', Types::BOOLEAN, ['default' => false]);
        $executions->addColumn('missed_count', Types::INTEGER, ['default' => 0]);
        $executions->addColumn('missed_until', Types::STRING, ['length' => 19, 'notnull' => false]);
        $executions->addColumn('parameters', Types::TEXT);
        $executions->addColumn('note', Types::TEXT, ['notnull' => false]);
        $executions->addColumn('started_ref', Types::STRING, ['length' => 255, 'notnull' => false]);
        $executions->setPrimaryKey(['id']);
        $executions->addIndex(['job_id', 'scheduled_at'], $this->executions.'_by_job');
        $executions->addIndex(['status', 'scheduled_at'], $this->executions.'_by_status');
        $executions->addIndex(['scheduled_at'], $this->executions.'_by_time');

        $overrides = $schema->createTable($this->overrides);
        $overrides->addColumn('job_id', Types::STRING, ['length' => 190]);
        $overrides->addColumn('paused', Types::BOOLEAN, ['default' => false]);
        $overrides->addColumn('paused_at', Types::STRING, ['length' => 19, 'notnull' => false]);
        $overrides->addColumn('paused_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $overrides->setPrimaryKey(['job_id']);

        $heartbeats = $schema->createTable($this->heartbeats);
        $heartbeats->addColumn('schedule_name', Types::STRING, ['length' => 64]);
        $heartbeats->addColumn('beat_at', Types::STRING, ['length' => 19]);
        $heartbeats->addColumn('worker', Types::STRING, ['length' => 190]);
        $heartbeats->setPrimaryKey(['schedule_name']);

        $jobs = $schema->createTable($this->jobs);
        $jobs->addColumn('name', Types::STRING, ['length' => 100]);
        $jobs->addColumn('target_id', Types::STRING, ['length' => 190]);
        $jobs->addColumn('schedule', Types::STRING, ['length' => 100]);
        $jobs->addColumn('parameters', Types::TEXT);
        $jobs->addColumn('overlap', Types::STRING, ['length' => 10]);
        $jobs->addColumn('missed', Types::STRING, ['length' => 10]);
        $jobs->addColumn('max_duration', Types::INTEGER, ['notnull' => false]);
        $jobs->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);
        $jobs->addColumn('jitter', Types::INTEGER, ['default' => 0]);
        $jobs->addColumn('environments', Types::STRING, ['length' => 255, 'notnull' => false]);
        $jobs->addColumn('created_by', Types::STRING, ['length' => 190]);
        $jobs->addColumn('created_at', Types::STRING, ['length' => 19]);
        $jobs->addColumn('updated_at', Types::STRING, ['length' => 19]);
        $jobs->setPrimaryKey(['name']);

        return $schema;
    }

    /**
     * @return list<string>
     */
    public function setupSql(): array
    {
        $manager = $this->connection->createSchemaManager();
        $platform = $this->connection->getDatabasePlatform();
        $comparator = $manager->createComparator();
        $sql = [];
        foreach ($this->schema()->getTables() as $table) {
            if (!$manager->tablesExist([$table->getName()])) {
                $sql = [...$sql, ...$platform->getCreateTableSQL($table)];
                continue;
            }

            $diff = $comparator->compareTables($manager->introspectTable($table->getName()), $table);
            if (!$diff->isEmpty()) {
                $sql = [...$sql, ...$platform->getAlterTableSQL($diff)];
            }
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    public function setup(): array
    {
        $sql = $this->setupSql();
        foreach ($sql as $statement) {
            $this->connection->executeStatement($statement);
        }

        return $sql;
    }

    private function time(\DateTimeImmutable $time): string
    {
        return $time->setTimezone($this->utc)->format(self::FORMAT);
    }

    private function read(string $time): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!'.self::FORMAT, $time, $this->utc) ?: throw new \UnexpectedValueException(\sprintf('"%s" is not a Headway time.', $time));
    }

    private function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private function nullableTime(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) && '' !== $value ? $this->read($value) : null;
    }

    private function nullableInt(mixed $value): ?int
    {
        return null === $value || '' === $value ? null : (int) $this->string($value);
    }

    private function nullableString(mixed $value): ?string
    {
        return null === $value ? null : $this->string($value);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Execution
    {
        $parameters = json_decode($this->string($row['parameters']), true);

        return new Execution(
            id: $this->string($row['id']),
            jobId: $this->string($row['job_id']),
            schedule: $this->string($row['schedule_name']),
            trigger: Trigger::from($this->string($row['trigger_type'])),
            status: ExecutionStatus::from($this->string($row['status'])),
            scheduledAt: $this->read($this->string($row['scheduled_at'])),
            enqueuedAt: $this->read($this->string($row['enqueued_at'])),
            operator: $this->nullableString($row['operator']),
            startedAt: $this->nullableTime($row['started_at']),
            finishedAt: $this->nullableTime($row['finished_at']),
            durationMs: $this->nullableInt($row['duration_ms']),
            worker: $this->nullableString($row['worker']),
            exitCode: $this->nullableInt($row['exit_code']),
            output: $this->nullableString($row['output']),
            errorClass: $this->nullableString($row['error_class']),
            errorMessage: $this->nullableString($row['error_message']),
            overran: (bool) $row['overran'],
            missedCount: (int) $this->string($row['missed_count']),
            missedUntil: $this->nullableTime($row['missed_until']),
            parameters: \is_array($parameters) ? array_filter($parameters, \is_string(...), \ARRAY_FILTER_USE_KEY) : [],
            note: $this->nullableString($row['note']),
            startedRef: $this->nullableString($row['started_ref'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateTargetJob(array $row): TargetJob
    {
        $parameters = json_decode($this->string($row['parameters']), true);
        $clean = [];
        foreach (\is_array($parameters) ? $parameters : [] as $key => $value) {
            if (\is_string($key) && (null === $value || \is_scalar($value)) && !\is_float($value)) {
                $clean[$key] = $value;
            }
        }

        return new TargetJob(
            name: $this->string($row['name']),
            targetId: $this->string($row['target_id']),
            schedule: $this->string($row['schedule']),
            parameters: $clean,
            policies: new Policies(
                OverlapPolicy::from($this->string($row['overlap'])),
                MissedRunPolicy::from($this->string($row['missed'])),
                $this->nullableInt($row['max_duration']),
                (int) $this->string($row['jitter'] ?? 0),
                null === ($row['environments'] ?? null) || '' === $row['environments'] ? [] : array_values(array_filter(explode(',', $this->string($row['environments'])))),
            ),
            timezone: $this->nullableString($row['timezone']),
            createdBy: $this->string($row['created_by']),
            createdAt: $this->nullableTime($row['created_at']),
        );
    }
}
