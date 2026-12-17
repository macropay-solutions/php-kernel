<?php

namespace MacropaySolutions\Kernel\Tests\Bus;

use MacropaySolutions\Kernel\Queue\CallQueuedCallable;
use MacropaySolutions\Kernel\Queue\UniqueCallQueuedCallable;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use MacropaySolutions\Kernel\Tests\Fixtures\Bus\BusSteps;

class BusChainedJobSettingsTest extends ApplicationTestCase
{
    public function testAChainedJobKeepsItsQueueAndAttemptSettings(): void
    {
        BusSteps::$log = [];
        $second = CallQueuedCallable::create([BusSteps::class, 'record', ['step' => 'second']])->onQueue('high');
        $second->tries = 7;
        $second->timeout = 30;

        CallQueuedCallable::create([BusSteps::class, 'record', ['step' => 'first']])->chain([$second])->dispatch();
        $this->artisan('queue:work', ['connection' => 'database', '--sleep' => 0]);

        $row = $this->db()->table('jobs')->first();
        $payload = \json_decode($row->payload, true);

        $this->assertSame('high', $row->queue);
        $this->assertSame(7, $payload['maxTries']);
        $this->assertSame(30, $payload['timeout']);
    }

    public function testAChainedUniqueJobStaysUnique(): void
    {
        BusSteps::$log = [];
        $second = UniqueCallQueuedCallable::create([BusSteps::class, 'record', ['step' => 'second']])
            ->setUniqueId('import-9');

        CallQueuedCallable::create([BusSteps::class, 'record', ['step' => 'first']])->chain([$second])->dispatch();
        $this->artisan('queue:work', ['connection' => 'database', '--sleep' => 0]);

        $payload = \json_decode($this->db()->table('jobs')->value('payload'), true);

        $this->assertStringEndsWith('import-9', (string)($payload['uniqueJobKey'] ?? ''));
    }
}
