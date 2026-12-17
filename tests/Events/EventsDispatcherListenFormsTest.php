<?php

namespace MacropaySolutions\Kernel\Tests\Events;

use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Queue\ShouldQueue;
use MacropaySolutions\Kernel\Events\Dispatcher;
use PHPUnit\Framework\TestCase;

class EventsDispatcherListenFormsTest extends TestCase
{
    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    public function testMapFormWildcardListenersAreCalled(): void
    {
        EventsDispatcherWildcardRecorder::$events = [];
        $dispatcher = new Dispatcher(new Container());
        $dispatcher->setTransactionManagerResolver(static fn() => null);

        $dispatcher->listen(['user.*' => [EventsDispatcherWildcardRecorder::class]]);
        $dispatcher->dispatch('user.login');

        $this->assertSame(['user.login'], EventsDispatcherWildcardRecorder::$events);
    }

    public function testAQueuedListenerWithAStaticHandleIsQueued(): void
    {
        EventsDispatcherStaticQueuedListener::$ran = 0;
        $queue = new EventsDispatcherListenFormsQueue();
        $container = new Container();
        Container::setInstance($container);
        $dispatcher = new Dispatcher($container);
        $dispatcher->setQueueResolver(static fn() => $queue);
        $dispatcher->setTransactionManagerResolver(static fn() => null);

        $dispatcher->listen(EventsDispatcherListenFormsEvent::class, EventsDispatcherStaticQueuedListener::class);
        $dispatcher->dispatch(new EventsDispatcherListenFormsEvent());

        $this->assertSame(0, EventsDispatcherStaticQueuedListener::$ran);
        $this->assertCount(1, $queue->jobs);
    }
}

class EventsDispatcherWildcardRecorder
{
    public static array $events = [];

    public function handle(string $event, array $payload): void
    {
        static::$events[] = $event;
    }
}

class EventsDispatcherStaticQueuedListener implements ShouldQueue
{
    public static int $ran = 0;

    public static function handle(EventsDispatcherListenFormsEvent $event): void
    {
        static::$ran++;
    }
}

class EventsDispatcherListenFormsEvent
{
}

class EventsDispatcherListenFormsQueue
{
    public array $jobs = [];

    public function connection($name = null): static
    {
        return $this;
    }

    public function pushOn($queue, $job): void
    {
        $this->jobs[] = $job;
    }
}
