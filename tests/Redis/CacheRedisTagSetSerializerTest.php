<?php

namespace MacropaySolutions\Kernel\Tests\Redis;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Cache\RedisStore;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Redis\RedisManager;
use PHPUnit\Framework\TestCase;

class CacheRedisTagSetSerializerTest extends TestCase
{
    private const PREFIX = 'cache-redis-tagset-test';

    private ?Container $previous;

    private RedisManager $redis;

    protected function setUp(): void
    {
        if (!\extension_loaded('redis') || false === ($socket = @\fsockopen('127.0.0.1', 6390, $errno, $error, 0.2))) {
            $this->markTestSkipped('No phpredis extension or Redis server on 127.0.0.1:6390.');
        }

        \fclose($socket);
        $this->previous = Container::getInstance();
        Container::setInstance(
            (new \ReflectionClass(CacheRedisTagSetSerializerTestApplication::class))->newInstanceWithoutConstructor()
        );
        $this->redis = new RedisManager(null, 'phpredis', ['default' => [
            'host' => '127.0.0.1',
            'port' => 6390,
            'database' => 14,
            'options' => ['serializer' => \Redis::SERIALIZER_PHP],
        ]]);
        $this->deleteTestKeys();
    }

    protected function tearDown(): void
    {
        if (isset($this->redis)) {
            $this->deleteTestKeys();
            Container::setInstance($this->previous);
        }
    }

    public function testTagsCanBeFlushedWithASerializer(): void
    {
        $store = new RedisStore($this->redis, self::PREFIX);
        $store->put('untagged', 'keep', 60);
        $store->tags(['t'])->put('a', 'v', 60);
        $store->tags(['t'])->put('b', 'w', 60);

        $this->assertSame('v', $store->tags(['t'])->get('a'));

        $store->tags(['t'])->flush();

        $this->assertNull($store->tags(['t'])->get('a'));
        $this->assertSame('keep', $store->get('untagged'));

        $store->tags(['t'])->put('a', 'new', 60);
        $this->assertSame('new', $store->tags(['t'])->get('a'));
    }

    public function testALegacySerializedVersionIsRepaired(): void
    {
        $store = new RedisStore($this->redis, self::PREFIX);
        $this->redis->connection()->setex(self::PREFIX . ':tag-version:t', 60, '1');
        $store->tags(['t'])->put('a', 'v', 60);

        $store->tags(['t'])->flush();

        $this->assertNull($store->tags(['t'])->get('a'));
    }

    private function deleteTestKeys(): void
    {
        $client = $this->redis->connection()->client();
        $keys = $client->keys(self::PREFIX . ':*');

        if ([] !== $keys && false !== $keys) {
            $client->del($keys);
        }
    }
}

class CacheRedisTagSetSerializerTestApplication extends Application
{
    public function environment(...$environments): mixed
    {
        return [] === $environments
            ? 'testing'
            : \in_array('testing', \is_array($environments[0]) ? $environments[0] : $environments, true);
    }
}
