<?php

use MacropaySolutions\Framework\Application;
use PHPUnit\Framework\TestCase;

/**
 * Resolution callbacks of a non-class abstract are found by key and never enter the type loops, while class and
 * interface ones still match subclasses and implementations.
 */
class AfterResolvingAliasWordTest extends TestCase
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

    public function testAWordFiresOnceThroughItsAliasesWithoutTheTypeLoop(): void
    {
        $app = new Application();
        $app->singleton('word.service', AfterResolvingAliasWordTestService::class);
        $app->alias('word.service', 'word.alias');
        // registered through the alias, stored under the word
        $app->afterResolving('word.alias', static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'word';
        });

        $app->make('word.alias');
        $app->make('word.service');

        $this->assertSame(['word'], self::$fired);
        $this->assertSame([], (new \ReflectionProperty($app, 'afterResolvingCallbacks'))->getValue($app));
    }

    public function testAllThreeStagesOfAWordFireInOrderWithoutTheTypeLoops(): void
    {
        $app = new Application();
        $app->bind('word.service', AfterResolvingAliasWordTestService::class);
        $app->alias('word.service', 'word.alias');
        $app->afterResolving('word.alias', static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'after';
        });
        $app->resolving('word.alias', static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'resolving';
        });
        $app->beforeResolving('word.alias', static function (string $abstract): void {
            AfterResolvingAliasWordTest::$fired[] = 'before ' . $abstract;
        });

        $app->make('word.alias');

        $this->assertSame(['before word.service', 'resolving', 'after'], self::$fired);

        foreach (['beforeResolvingCallbacks', 'resolvingCallbacks', 'afterResolvingCallbacks'] as $property) {
            $this->assertSame([], (new \ReflectionProperty($app, $property))->getValue($app), $property);
        }
    }

    public function testAnOverrideWrittenBeforeTheWordMapsStillFiresTheirCallbacksOnce(): void
    {
        $app = new AfterResolvingAliasWordTestLegacyApplication();
        $app->bind('word.service', AfterResolvingAliasWordTestService::class);
        $app->resolving('word.service', static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'resolving';
        });
        $app->afterResolving('word.service', static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'after';
        });

        $app->make('word.service');

        $this->assertSame(['resolving', 'after'], self::$fired);
    }

    public function testAnInterfaceStillFiresForAnImplementation(): void
    {
        $app = new Application();
        $app->beforeResolving(AfterResolvingAliasWordTestContract::class, static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'before contract';
        });
        $app->resolving(AfterResolvingAliasWordTestContract::class, static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'resolving contract';
        });
        $app->afterResolving(AfterResolvingAliasWordTestContract::class, static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'contract';
        });

        $app->make(AfterResolvingAliasWordTestService::class);

        $this->assertSame(['before contract', 'resolving contract', 'contract'], self::$fired);
    }

    public function testAGlobalClassStillFiresForASubclass(): void
    {
        $app = new Application();
        $app->afterResolving(AfterResolvingAliasWordTestService::class, static function (): void {
            AfterResolvingAliasWordTest::$fired[] = 'parent';
        });

        $app->make(AfterResolvingAliasWordTestChild::class);

        $this->assertSame(['parent'], self::$fired);
    }

    public function testAStringWithoutCallbackIsIgnored(): void
    {
        $app = new Application();
        $app->beforeResolving('word.service');
        $app->resolving('word.service');
        $app->afterResolving('word.service');

        $app->make(AfterResolvingAliasWordTestService::class);

        $this->assertSame([], self::$fired);
    }
}

class AfterResolvingAliasWordTestLegacyApplication extends Application
{
    /**
     * The form request override of older templates, copied from the parent before the binding name maps existed
     */
    protected function fireResolvingCallbacks($abstract, $object)
    {
        $this->fireCallbackArray($object, $this->globalResolvingCallbacks);
        $this->fireCallbackArray($object, $this->getResolvingCallbacksForType($abstract, $object));
        $this->fireAfterResolvingCallbacks($abstract, $object);
    }
}

interface AfterResolvingAliasWordTestContract
{
}

class AfterResolvingAliasWordTestService implements AfterResolvingAliasWordTestContract
{
}

class AfterResolvingAliasWordTestChild extends AfterResolvingAliasWordTestService
{
}
