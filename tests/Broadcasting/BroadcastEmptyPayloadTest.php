<?php

namespace MacropaySolutions\Kernel\Tests\Broadcasting;

use MacropaySolutions\Kernel\Broadcasting\BroadcastEvent;
use MacropaySolutions\Kernel\Contracts\Broadcasting\ShouldBroadcast;
use PHPUnit\Framework\TestCase;

class BroadcastEmptyPayloadTest extends TestCase
{
    public function testAnEmptyBroadcastWithIsAValidPayload(): void
    {
        $event = new class implements ShouldBroadcast {
            public function broadcastOn(): array
            {
                return ['pings'];
            }

            public function broadcastWith(): array
            {
                return [];
            }
        };

        $callable = (new BroadcastEvent($event))->toStorableCallable();

        $this->assertSame(['socket' => null], $callable->storableCallable[2]['payload']);
    }
}
