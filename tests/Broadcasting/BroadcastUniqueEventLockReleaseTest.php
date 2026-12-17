<?php

namespace MacropaySolutions\Kernel\Tests\Broadcasting;

use MacropaySolutions\Kernel\Broadcasting\Channel;
use MacropaySolutions\Kernel\Contracts\Broadcasting\ShouldBeUnique;
use MacropaySolutions\Kernel\Contracts\Broadcasting\ShouldBroadcast;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use Monolog\Handler\NullHandler;

class BroadcastUniqueEventLockReleaseTest extends ApplicationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->configure('broadcasting');
        $this->app->configure('logging');
        $config = $this->app->make('config');
        $config->set('broadcasting.default', 'log');
        $config->set('logging.default', 'null');
        $config->set('logging.channels.null', ['driver' => 'monolog', 'handler' => NullHandler::class]);
    }

    public function testTheLockIsReleasedOnceTheWorkerBroadcastsTheEvent(): void
    {
        $events = $this->app->make('events');

        $events->dispatch(new BroadcastUniqueStockChanged(3));
        $events->dispatch(new BroadcastUniqueStockChanged(3));
        $this->assertSame(1, $this->db()->table('jobs')->count());

        $payload = \json_decode($this->db()->table('jobs')->value('payload'), true);
        $this->assertNotSame('', (string)($payload['uniqueJobKey'] ?? ''));

        $this->artisan('queue:work', ['connection' => 'database', '--sleep' => 0]);
        $this->assertSame(0, $this->db()->table('jobs')->count());

        $events->dispatch(new BroadcastUniqueStockChanged(3));
        $this->assertSame(1, $this->db()->table('jobs')->count());
    }
}

class BroadcastUniqueStockChanged implements ShouldBroadcast, ShouldBeUnique
{
    public string $uniqueId;

    public function __construct(public int $productId)
    {
        $this->uniqueId = (string)$productId;
    }

    public function broadcastOn(): array
    {
        return [new Channel('stock')];
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->productId];
    }
}
