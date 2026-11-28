<?php

declare(strict_types=1);

namespace Headway\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Headway\Execution\Doctrine\DoctrineStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

abstract class StorageTestCase extends TestCase
{
    protected MockClock $clock;
    protected DoctrineStorage $storage;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 14:06:00', 'UTC');
        $this->storage = new DoctrineStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->clock);
        $this->storage->setup();
    }

    protected function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
