<?php

namespace MacropaySolutions\Kernel\Tests\Cache;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Cache\ArrayStore;
use MacropaySolutions\Kernel\Container\Container;
use PHPUnit\Framework\TestCase;

class CacheRedisTaggedCacheTest extends TestCase
{
    private ?Container $previous;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        Container::setInstance(
            (new \ReflectionClass(CacheRedisTaggedCacheTestApplication::class))->newInstanceWithoutConstructor()
        );
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    public function testATagNameCannotForgeTheNamespaceOfAnotherTagSet(): void
    {
        $store = new ArrayStore();
        $store->tags(['tenantA', 'reports'])->put('summary', 'secret', 60);

        $this->assertNull($store->tags(['reports:1|tenantA'])->get('summary'));
        $this->assertSame('secret', $store->tags(['reports', 'tenantA'])->get('summary'));

        $store->tags(['tenantA'])->flush();

        $this->assertNull($store->tags(['reports:1|tenantA'])->get('summary'));
    }

    public function testTaggedPutManyWritesTaggedKeysOnly(): void
    {
        $store = new ArrayStore();
        $store->put('config', 'global', 60);

        $this->assertTrue($store->tags(['tenantB'])->putMany(['config' => 'tenant', 'other' => 'x'], 60));

        $this->assertSame('global', $store->get('config'));
        $this->assertNull($store->get('other'));
        $this->assertSame('tenant', $store->tags(['tenantB'])->get('config'));
        $this->assertSame('x', $store->tags(['tenantB'])->get('other'));
    }
}

class CacheRedisTaggedCacheTestApplication extends Application
{
    public function environment(...$environments): mixed
    {
        return [] === $environments
            ? 'testing'
            : \in_array('testing', \is_array($environments[0]) ? $environments[0] : $environments, true);
    }
}
