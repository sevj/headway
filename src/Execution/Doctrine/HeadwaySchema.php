<?php

declare(strict_types=1);

namespace Headway\Execution\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Switchyard\Kit\Doctrine\UtcDateTimeImmutableType;
use Switchyard\Kit\Schema\DbalSchemaProvider;
use Switchyard\Kit\Schema\UpgradeStep;

/**
 * @internal
 */
final class HeadwaySchema extends DbalSchemaProvider
{
    private const string TIME = UtcDateTimeImmutableType::NAME;

    private string $executions;
    private string $overrides;
    private string $heartbeats;
    private string $jobs;
    private string $locks;
    private string $workers;

    public function __construct(Connection $connection, string $tablePrefix = 'headway_')
    {
        parent::__construct($connection);
        if (!Type::hasType(self::TIME)) {
            Type::addType(self::TIME, UtcDateTimeImmutableType::class);
        }
        $this->executions = $tablePrefix.'execution';
        $this->overrides = $tablePrefix.'override';
        $this->heartbeats = $tablePrefix.'heartbeat';
        $this->jobs = $tablePrefix.'job';
        $this->locks = $tablePrefix.'lock';
        $this->workers = $tablePrefix.'worker';
    }

    public function product(): string
    {
        return 'headway';
    }

    protected function define(Schema $schema): void
    {
        $executions = $schema->createTable($this->executions);
        $executions->addColumn('id', Types::STRING, ['length' => 26]);
        $executions->addColumn('job_id', Types::STRING, ['length' => 190]);
        $executions->addColumn('schedule_name', Types::STRING, ['length' => 64]);
        $executions->addColumn('trigger_type', Types::STRING, ['length' => 16]);
        $executions->addColumn('operator', Types::STRING, ['length' => 190, 'notnull' => false]);
        $executions->addColumn('status', Types::STRING, ['length' => 20]);
        $executions->addColumn('scheduled_at', self::TIME);
        $executions->addColumn('enqueued_at', self::TIME);
        $executions->addColumn('started_at', self::TIME, ['notnull' => false]);
        $executions->addColumn('finished_at', self::TIME, ['notnull' => false]);
        $executions->addColumn('duration_ms', Types::BIGINT, ['notnull' => false]);
        $executions->addColumn('worker', Types::STRING, ['length' => 190, 'notnull' => false]);
        $executions->addColumn('exit_code', Types::INTEGER, ['notnull' => false]);
        $executions->addColumn('output', Types::TEXT, ['notnull' => false]);
        $executions->addColumn('error_class', Types::STRING, ['length' => 255, 'notnull' => false]);
        $executions->addColumn('error_message', Types::TEXT, ['notnull' => false]);
        $executions->addColumn('overran', Types::BOOLEAN, ['default' => false]);
        $executions->addColumn('missed_count', Types::INTEGER, ['default' => 0]);
        $executions->addColumn('missed_until', self::TIME, ['notnull' => false]);
        $executions->addColumn('parameters', Types::JSON);
        $executions->addColumn('note', Types::TEXT, ['notnull' => false]);
        $executions->addColumn('started_ref', Types::STRING, ['length' => 255, 'notnull' => false]);
        $executions->setPrimaryKey(['id']);
        $executions->addIndex(['job_id', 'scheduled_at'], $this->executions.'_by_job');
        $executions->addIndex(['status', 'scheduled_at'], $this->executions.'_by_status');
        $executions->addIndex(['scheduled_at'], $this->executions.'_by_time');

        $overrides = $schema->createTable($this->overrides);
        $overrides->addColumn('job_id', Types::STRING, ['length' => 190]);
        $overrides->addColumn('paused', Types::BOOLEAN, ['default' => false]);
        $overrides->addColumn('paused_at', self::TIME, ['notnull' => false]);
        $overrides->addColumn('paused_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $overrides->setPrimaryKey(['job_id']);

        $heartbeats = $schema->createTable($this->heartbeats);
        $heartbeats->addColumn('schedule_name', Types::STRING, ['length' => 64]);
        $heartbeats->addColumn('beat_at', self::TIME);
        $heartbeats->addColumn('worker', Types::STRING, ['length' => 190]);
        $heartbeats->setPrimaryKey(['schedule_name']);

        $jobs = $schema->createTable($this->jobs);
        $jobs->addColumn('name', Types::STRING, ['length' => 100]);
        $jobs->addColumn('target_id', Types::STRING, ['length' => 190]);
        $jobs->addColumn('schedule', Types::STRING, ['length' => 100]);
        $jobs->addColumn('parameters', Types::JSON);
        $jobs->addColumn('overlap', Types::STRING, ['length' => 10]);
        $jobs->addColumn('missed', Types::STRING, ['length' => 10]);
        $jobs->addColumn('max_duration', Types::INTEGER, ['notnull' => false]);
        $jobs->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);
        $jobs->addColumn('jitter', Types::INTEGER, ['default' => 0]);
        $jobs->addColumn('environments', Types::STRING, ['length' => 255, 'notnull' => false]);
        $jobs->addColumn('created_by', Types::STRING, ['length' => 190]);
        $jobs->addColumn('created_at', self::TIME);
        $jobs->addColumn('updated_at', self::TIME);
        $jobs->setPrimaryKey(['name']);

        $locks = $schema->createTable($this->locks);
        $locks->addColumn('job_id', Types::STRING, ['length' => 190]);
        $locks->addColumn('execution_id', Types::STRING, ['length' => 26]);
        $locks->addColumn('worker', Types::STRING, ['length' => 190]);
        $locks->addColumn('acquired_at', self::TIME);
        $locks->addColumn('expires_at', self::TIME);
        $locks->setPrimaryKey(['job_id']);

        $workers = $schema->createTable($this->workers);
        $workers->addColumn('instance', Types::STRING, ['length' => 190]);
        $workers->addColumn('host', Types::STRING, ['length' => 190]);
        $workers->addColumn('pid', Types::INTEGER);
        $workers->addColumn('started_at', self::TIME);
        $workers->setPrimaryKey(['instance']);
        $workers->addIndex(['host', 'pid'], $this->workers.'_by_process');
    }

    protected function upgradeSteps(): array
    {
        $columns = [
            $this->executions => ['scheduled_at' => true, 'enqueued_at' => true, 'started_at' => false, 'finished_at' => false, 'missed_until' => false, 'parameters' => null],
            $this->overrides => ['paused_at' => false],
            $this->heartbeats => ['beat_at' => true],
            $this->jobs => ['created_at' => true, 'updated_at' => true, 'parameters' => null],
        ];
        $platform = $this->connection()->getDatabasePlatform();

        if ($platform instanceof PostgreSQLPlatform) {
            return [new UpgradeStep('0.7-typed-columns', array_keys($columns), static function () use ($columns): iterable {
                foreach ($columns as $table => $changes) {
                    foreach ($changes as $column => $required) {
                        yield null === $required
                            ? \sprintf('ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT, ALTER COLUMN %2$s TYPE JSON USING %2$s::json', $table, $column)
                            : \sprintf('ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT, ALTER COLUMN %2$s TYPE TIMESTAMP(0) WITHOUT TIME ZONE USING %2$s::timestamp(0) without time zone', $table, $column);
                    }
                }
            })];
        }

        if ($platform instanceof AbstractMySQLPlatform) {
            return [new UpgradeStep('0.7-typed-columns', array_keys($columns), static function () use ($columns): iterable {
                foreach ($columns as $table => $changes) {
                    foreach ($changes as $column => $required) {
                        yield \sprintf('ALTER TABLE %s MODIFY %s %s %s', $table, $column, null === $required ? 'JSON' : 'DATETIME', false === $required ? 'DEFAULT NULL' : 'NOT NULL');
                    }
                }
            })];
        }

        return [new UpgradeStep('0.7-typed-columns', [], static fn (): array => [])];
    }
}
