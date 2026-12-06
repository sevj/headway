<?php

declare(strict_types=1);

namespace Headway\Tests\Unit\Execution;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\Trigger;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;

/**
 * The suite's health and a Headway page ask the same things in one request: they are read once.
 */
final class StorageReadingsTest extends TestCase
{
    public function testWhatTheHealthAndThePageBothAskIsReadOnceUntilAWrite(): void
    {
        $queries = new class extends AbstractLogger {
            public int $count = 0;

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if (str_starts_with((string) $message, 'Executing')) {
                    ++$this->count;
                }
            }
        };
        $clock = new MockClock('2026-11-28 14:06:00', 'UTC');
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([new Middleware($queries)]));
        $storage = new DoctrineStorage($connection, $clock);
        $storage->setup();
        $since = $clock->now()->modify('-24 hours');
        $storage->enqueue('app.shipments', '* * * * *', Trigger::Schedule, $clock->now());
        $queries->count = 0;

        foreach ([1, 2] as $reader) {
            self::assertSame(['scheduled' => 1], $storage->countByStatus($since));
            self::assertSame([], $storage->paused());
            self::assertSame([], $storage->heartbeats());
        }
        self::assertSame(3, $queries->count, 'One query each, whoever asks.');

        $storage->pause('app.shipments', 'ops');
        self::assertArrayHasKey('app.shipments', $storage->paused(), 'A write forgets what was read.');

        $storage->reset();
        $queries->count = 0;
        $storage->heartbeats();
        self::assertSame(1, $queries->count, 'A new request reads again.');
    }
}
