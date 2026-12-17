<?php

namespace MacropaySolutions\Kernel\Tests\Redis;

use MacropaySolutions\Kernel\Cache\RateLimiter;
use MacropaySolutions\Kernel\Cache\RedisStore;
use MacropaySolutions\Kernel\Cache\Repository;
use MacropaySolutions\Kernel\Redis\RedisManager;
use PHPUnit\Framework\TestCase;

/**
 * With a phpredis serializer, add() stored its value unpacked (get() then failed), and the rate limiter must keep
 * its counter raw for INCR. Needs a Redis server on 127.0.0.1:6379; only its own keys are deleted.
 */
class PhpRedisSerializerTest extends TestCase
{
    private RedisManager $redis;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\extension_loaded('redis') || false === ($socket = @\fsockopen('127.0.0.1', 6379, $errno, $error, 0.2))) {
            $this->markTestSkipped('No phpredis extension or Redis server on 127.0.0.1:6379.');
        }

        \fclose($socket);

        $this->redis = new RedisManager(null, 'phpredis', ['default' => [
            'host' => '127.0.0.1',
            'port' => 6379,
            'database' => 15,
            'options' => ['serializer' => \Redis::SERIALIZER_PHP],
        ]]);
        $this->deleteTestKeys();
    }

    protected function tearDown(): void
    {
        if (isset($this->redis)) {
            $this->deleteTestKeys();
        }

        parent::tearDown();
    }

    public function testAddedValuesAreReadLikePutOnes(): void
    {
        $store = new RedisStore($this->redis, 'kernel-serializer-test:');

        $store->put('put', ['a' => 1], 60);
        $this->assertTrue($store->add('added', ['a' => 1], 60));
        $this->assertFalse($store->add('added', ['a' => 2], 60));

        $this->assertSame(['a' => 1], $store->get('put'));
        $this->assertSame(['a' => 1], $store->get('added'));
    }

    public function testTheRateLimiterCountsWithASerializer(): void
    {
        $limiter = new RateLimiter(new Repository(new RedisStore($this->redis, 'kernel-serializer-test:')));

        $limiter->hit('key');
        $limiter->hit('key');

        $this->assertSame(2, (int)$limiter->attempts('key'));
        $this->assertTrue($limiter->tooManyAttempts('key', 2));
        // the serializer is set back after the raw counter calls
        $client = $this->redis->connection()->client();
        $this->assertSame(\Redis::SERIALIZER_PHP, $client->getOption(\Redis::OPT_SERIALIZER));
    }

    private function deleteTestKeys(): void
    {
        $client = $this->redis->connection()->client();
        $keys = $client->keys('kernel-serializer-test:*');

        if ([] !== $keys) {
            $client->del($keys);
        }
    }
}
