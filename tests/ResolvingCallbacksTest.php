<?php

use MacropaySolutions\Framework\Application;
use PHPUnit\Framework\TestCase;

/**
 * Resolution callbacks are skipped while none is registered and fire, typed and global, once one is.
 */
class ResolvingCallbacksTest extends TestCase
{
    public static array $fired = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$fired = [];
    }

    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testNothingFiresWithoutCallbacks(): void
    {
        $this->assertInstanceOf(ResolvingCallbacksTestService::class, (new Application())->make(
            ResolvingCallbacksTestService::class
        ));
        $this->assertSame([], self::$fired);
    }

    public function testTypedCallbacksFireInOrder(): void
    {
        $app = new Application();
        $app->beforeResolving(ResolvingCallbacksTestService::class, [ResolvingCallbacksTestListener::class, 'before']);
        $app->resolving(ResolvingCallbacksTestService::class, [ResolvingCallbacksTestListener::class, 'resolving']);
        $app->afterResolving(ResolvingCallbacksTestService::class, [ResolvingCallbacksTestListener::class, 'after']);

        $app->make(ResolvingCallbacksTestService::class);

        $this->assertSame(['before', 'resolving', 'after'], self::$fired);
    }

    public function testGlobalCallbacksFireForStringsAndArrayCallables(): void
    {
        $app = new Application();
        $app->resolving([ResolvingCallbacksTestListener::class, 'globalResolving']);
        $app->afterResolving([ResolvingCallbacksTestListener::class, 'globalAfter']);

        $app->make(ResolvingCallbacksTestService::class);
        $app->make([ResolvingCallbacksTestFactory::class, 'create']);

        $this->assertSame(['globalResolving', 'globalAfter', 'globalResolving', 'globalAfter'], self::$fired);
    }

    public function testOnlyAGlobalBeforeCallbackStillFires(): void
    {
        $app = new Application();
        $app->beforeResolving([ResolvingCallbacksTestListener::class, 'globalBefore']);

        $app->make(ResolvingCallbacksTestService::class);

        $this->assertSame(['globalBefore'], self::$fired);
    }
}

class ResolvingCallbacksTestService
{
}

class ResolvingCallbacksTestFactory
{
    public static function create(): ResolvingCallbacksTestService
    {
        return new ResolvingCallbacksTestService();
    }
}

class ResolvingCallbacksTestListener
{
    public static function before(): void
    {
        ResolvingCallbacksTest::$fired[] = 'before';
    }

    public static function resolving(): void
    {
        ResolvingCallbacksTest::$fired[] = 'resolving';
    }

    public static function after(): void
    {
        ResolvingCallbacksTest::$fired[] = 'after';
    }

    public static function globalBefore(): void
    {
        ResolvingCallbacksTest::$fired[] = 'globalBefore';
    }

    public static function globalResolving(): void
    {
        ResolvingCallbacksTest::$fired[] = 'globalResolving';
    }

    public static function globalAfter(): void
    {
        ResolvingCallbacksTest::$fired[] = 'globalAfter';
    }
}
