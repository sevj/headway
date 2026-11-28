<?php

declare(strict_types=1);

namespace Headway\Health;

use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Where the schedule state and the locks live: in the worker's memory, on one server, or shared.
 *
 * @internal
 */
enum StoreKind: string
{
    case Memory = 'memory';
    case Local = 'local';
    case Shared = 'shared';
    case Unknown = 'unknown';

    private const array LOCAL_CACHES = ['FilesystemAdapter', 'FilesystemTagAwareAdapter', 'PhpFilesAdapter', 'PhpArrayAdapter', 'ApcuAdapter'];
    private const array MEMORY_CACHES = ['ArrayAdapter', 'NullAdapter'];
    private const array SHARED_CACHES = ['RedisAdapter', 'RedisTagAwareAdapter', 'MemcachedAdapter', 'PdoAdapter', 'DoctrineDbalAdapter', 'CouchbaseCollectionAdapter'];
    private const array LOCAL_LOCKS = ['FlockStore', 'SemaphoreStore'];
    private const array MEMORY_LOCKS = ['InMemoryStore', 'NullStore'];

    public static function ofCache(?object $pool): self
    {
        for ($depth = 0; null !== $pool && $depth < 5; ++$depth) {
            $class = (new \ReflectionClass($pool))->getShortName();
            if (\in_array($class, self::MEMORY_CACHES, true)) {
                return self::Memory;
            }
            if (\in_array($class, self::LOCAL_CACHES, true)) {
                return self::Local;
            }
            if (\in_array($class, self::SHARED_CACHES, true)) {
                return self::Shared;
            }
            $inner = method_exists($pool, 'getPool') ? $pool->getPool() : null;
            $pool = $inner instanceof AdapterInterface ? $inner : null;
        }

        return self::Unknown;
    }

    public static function ofLocks(?LockFactory $locks): self
    {
        if (null === $locks) {
            return self::Unknown;
        }

        try {
            $store = (new \ReflectionProperty(LockFactory::class, 'store'))->getValue($locks);
        } catch (\ReflectionException) {
            return self::Unknown;
        }
        if (!\is_object($store)) {
            return self::Unknown;
        }
        $class = (new \ReflectionClass($store))->getShortName();

        return match (true) {
            \in_array($class, self::MEMORY_LOCKS, true) => self::Memory,
            \in_array($class, self::LOCAL_LOCKS, true) => self::Local,
            default => self::Shared,
        };
    }
}
