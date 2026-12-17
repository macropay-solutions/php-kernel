<?php

namespace MacropaySolutions\Kernel\Tests\Cache;

use MacropaySolutions\Kernel\Cache\FileStore;
use MacropaySolutions\Kernel\Filesystem\Filesystem;
use MacropaySolutions\Kernel\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * refreshIfOwned() read the lock file as one serialized array, but add() writes a 10 digit expiration followed by
 * the serialized owner: a file lock was never refreshed (and a warning was raised).
 */
class FileLockRefreshTest extends TestCase
{
    private string $directory;

    private FileStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = \sys_get_temp_dir() . '/file-lock-refresh-' . \bin2hex(\random_bytes(6));
        $this->store = new FileStore(new Filesystem(), $this->directory);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        (new Filesystem())->deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function testTheOwnerRefreshesTheLock(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_000));
        $lock = $this->store->lock('job', 10, 'owner');

        $this->assertTrue($lock->get());
        $this->assertTrue($lock->refresh(100));

        // past the first 10 seconds the lock is still held
        Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_050));
        $this->assertFalse($this->store->lock('job', 10, 'other')->get());

        Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_101));
        $this->assertTrue($this->store->lock('job', 10, 'other')->get());
    }

    public function testAnotherOwnerOrAnExpiredLockIsNotRefreshed(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_000));
        $this->assertTrue($this->store->lock('job', 10, 'owner')->get());

        $this->assertFalse($this->store->lock('job', 10, 'other')->refresh(100));
        $this->assertFalse($this->store->lock('missing', 10, 'owner')->refresh(100));

        Carbon::setTestNow(Carbon::createFromTimestamp(1_800_000_011));
        $this->assertFalse($this->store->lock('job', 10, 'owner')->refresh(100));
    }

    public function testARefreshedLockIsReleasedByItsOwner(): void
    {
        $lock = $this->store->lock('job', 10, 'owner');

        $this->assertTrue($lock->get());
        $this->assertTrue($lock->refresh());
        $this->assertTrue($lock->release());
        $this->assertTrue($this->store->lock('job', 10, 'other')->get());
    }
}
