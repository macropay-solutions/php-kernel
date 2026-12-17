<?php

namespace MacropaySolutions\Kernel\Tests\Events;

use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Queue\ShouldQueue;
use MacropaySolutions\Kernel\Events\CallQueuedListener;
use MacropaySolutions\Kernel\Events\Dispatcher;
use PHPUnit\Framework\TestCase;

class EventsQueuedListenerOptionsTest extends TestCase
{
    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    public function testRetryUntilDateAndBackoffArrayAreAccepted(): void
    {
        $queue = new EventsQueuedListenerOptionsQueue();
        $container = new Container();
        Container::setInstance($container);
        $dispatcher = new Dispatcher($container);
        $dispatcher->setQueueResolver(static fn() => $queue);
        $dispatcher->setTransactionManagerResolver(static fn() => null);
        $dispatcher->listen(EventsQueuedListenerOptionsEvent::class, EventsQueuedListenerOptionsListener::class);

        $dispatcher->dispatch(new EventsQueuedListenerOptionsEvent());

        $this->assertCount(1, $queue->jobs);
        $this->assertSame(EventsQueuedListenerOptionsListener::$until->getTimestamp(), $queue->jobs[0]->retryUntil);
        $this->assertSame([1, 5, 10], $queue->jobs[0]->backoff);
    }
}

class EventsQueuedListenerOptionsEvent
{
}

class EventsQueuedListenerOptionsListener implements ShouldQueue
{
    public static ?\DateTimeImmutable $until = null;

    public $backoff = [1, 5, 10];

    public function handle(EventsQueuedListenerOptionsEvent $event): void
    {
    }

    public function retryUntil(): \DateTimeImmutable
    {
        return static::$until = new \DateTimeImmutable('+5 minutes');
    }
}

class EventsQueuedListenerOptionsQueue
{
    /**
     * @var CallQueuedListener[]
     */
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
