<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Cache\ApcStore;
use MacropaySolutions\Kernel\Cache\ArrayStore;
use MacropaySolutions\Kernel\Cache\Repository;
use MacropaySolutions\Kernel\Config\Repository as Config;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Cache\Lock;
use MacropaySolutions\Kernel\Contracts\Cache\Store;
use MacropaySolutions\Kernel\Database\Console\Migrations\MigrateCommand;
use PHPUnit\Framework\TestCase;

/**
 * Migrations run without a lock on a cache store that has no locks, and the default lock outlives long migrations.
 */
class DbCoreMigrationLockFallbackTest extends TestCase
{
    public function testNoLockForAStoreWithoutLocks(): void
    {
        $store = (new \ReflectionClass(ApcStore::class))->newInstanceWithoutConstructor();

        $this->assertNull($this->lockFor($store, []));
    }

    public function testConfiguredTtlIsUsed(): void
    {
        $lock = $this->lockFor(new ArrayStore(), ['migrations_lock_ttl' => 7200]);

        $this->assertSame(7200, (new \ReflectionProperty($lock, 'seconds'))->getValue($lock));
    }

    private function lockFor(Store $store, array $database): ?Lock
    {
        $app = new Container();
        $app->instance('config', new Config(['database' => $database]));
        $app->instance('cache', new class (new Repository($store)) {
            public function __construct(private Repository $repository)
            {
            }

            public function store(): Repository
            {
                return $this->repository;
            }
        });

        $command = (new \ReflectionClass(MigrateCommand::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($command, 'app'))->setValue($command, $app);

        return (new \ReflectionMethod($command, 'getMigrationLock'))->invoke($command);
    }
}
