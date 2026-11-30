<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\Types;
use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\Doctrine\HeadwaySchema;
use Headway\Execution\ExecutionStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Schema\DbalSchemaProvider;
use Symfony\Component\Clock\MockClock;

final class HeadwaySchemaTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function databases(): iterable
    {
        yield 'sqlite' => ['sqlite3:///:memory:'];
        foreach (['postgresql' => 'HEADWAY_TEST_POSTGRESQL', 'mysql' => 'HEADWAY_TEST_MYSQL'] as $name => $variable) {
            $url = getenv($variable);
            if (\is_string($url) && '' !== $url) {
                yield $name => [$url];
            }
        }
    }

    #[DataProvider('databases')]
    public function testAFreshInstallHasNothingLeftAndRecordsTheStep(string $url): void
    {
        $connection = $this->connect($url);
        $schema = new HeadwaySchema($connection);

        $schema->apply();

        self::assertSame([], $schema->pendingSql());
        self::assertSame(['0.7-typed-columns'], $connection->fetchFirstColumn('SELECT step FROM '.DbalSchemaProvider::VERSION_TABLE." WHERE product = 'headway'"));
    }

    #[DataProvider('databases')]
    public function testAnInstallWithTextColumnsIsConvertedWithItsRows(string $url): void
    {
        $connection = $this->connect($url);
        foreach ($this->previousVersion()->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }
        $connection->insert('headway_execution', [
            'id' => '01KB0000000000000000000001', 'job_id' => 'console:app:sync', 'schedule_name' => 'default', 'trigger_type' => 'schedule',
            'status' => 'succeeded', 'scheduled_at' => '2026-11-28 14:00:00', 'enqueued_at' => '2026-11-28 14:00:01',
            'started_at' => '2026-11-28 14:00:02', 'finished_at' => '2026-11-28 14:00:05', 'duration_ms' => 3000,
            'missed_count' => 0, 'parameters' => '{"since":"yesterday"}',
        ]);
        $connection->insert('headway_override', ['job_id' => 'console:app:sync', 'paused' => true, 'paused_at' => '2026-11-28 15:00:00', 'paused_by' => 'ops'], ['paused' => Types::BOOLEAN]);
        $connection->insert('headway_heartbeat', ['schedule_name' => 'default', 'beat_at' => '2026-11-28 15:01:00', 'worker' => 'web-1:42']);
        $connection->insert('headway_job', [
            'name' => 'sync', 'target_id' => 'fluxx.workflow.sync', 'schedule' => '0 * * * *', 'parameters' => '{"full":true}',
            'overlap' => 'skip', 'missed' => 'skip', 'jitter' => 0, 'created_by' => 'ops', 'created_at' => '2026-11-27 09:00:00', 'updated_at' => '2026-11-27 09:30:00',
        ]);

        $storage = new DoctrineStorage($connection, new MockClock('2026-11-28 16:00:00', 'UTC'));
        self::assertNotSame([], $storage->setupSql());
        $storage->setup();

        self::assertSame([], $storage->setupSql());
        $execution = $storage->get('01KB0000000000000000000001');
        self::assertNotNull($execution);
        self::assertSame(ExecutionStatus::Succeeded, $execution->status);
        self::assertSame('2026-11-28T14:00:00+00:00', $execution->scheduledAt->format(\DATE_ATOM));
        self::assertSame('2026-11-28T14:00:05+00:00', $execution->finishedAt?->format(\DATE_ATOM));
        self::assertSame(['since' => 'yesterday'], $execution->parameters);
        self::assertSame('2026-11-28T15:00:00+00:00', $storage->paused()['console:app:sync']['paused_at']->format(\DATE_ATOM));
        self::assertSame('2026-11-28T15:01:00+00:00', $storage->heartbeats()['default']['at']->format(\DATE_ATOM));
        self::assertSame(['full' => true], $storage->targetJob('sync')?->parameters);
        self::assertCount(1, $storage->between(new \DateTimeImmutable('2026-11-28 13:00:00'), new \DateTimeImmutable('2026-11-28 15:00:00')));
    }

    private function connect(string $url): Connection
    {
        $connection = DriverManager::getConnection(new DsnParser(['sqlite3' => 'pdo_sqlite', 'postgresql' => 'pdo_pgsql', 'mysql' => 'pdo_mysql'])->parse($url));
        $manager = $connection->createSchemaManager();
        foreach (['headway_execution', 'headway_override', 'headway_heartbeat', 'headway_job', DbalSchemaProvider::VERSION_TABLE] as $table) {
            if ($manager->tablesExist([$table])) {
                $manager->dropTable($table);
            }
        }

        return $connection;
    }

    private function previousVersion(): Schema
    {
        $schema = new Schema();
        $executions = $schema->createTable('headway_execution');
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
        $executions->addIndex(['job_id', 'scheduled_at'], 'headway_execution_by_job');
        $executions->addIndex(['status', 'scheduled_at'], 'headway_execution_by_status');
        $executions->addIndex(['scheduled_at'], 'headway_execution_by_time');

        $overrides = $schema->createTable('headway_override');
        $overrides->addColumn('job_id', Types::STRING, ['length' => 190]);
        $overrides->addColumn('paused', Types::BOOLEAN, ['default' => false]);
        $overrides->addColumn('paused_at', Types::STRING, ['length' => 19, 'notnull' => false]);
        $overrides->addColumn('paused_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $overrides->setPrimaryKey(['job_id']);

        $heartbeats = $schema->createTable('headway_heartbeat');
        $heartbeats->addColumn('schedule_name', Types::STRING, ['length' => 64]);
        $heartbeats->addColumn('beat_at', Types::STRING, ['length' => 19]);
        $heartbeats->addColumn('worker', Types::STRING, ['length' => 190]);
        $heartbeats->setPrimaryKey(['schedule_name']);

        $jobs = $schema->createTable('headway_job');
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
}
