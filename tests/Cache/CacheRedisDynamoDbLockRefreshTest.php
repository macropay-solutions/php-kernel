<?php

namespace MacropaySolutions\Kernel\Tests\Cache;

use MacropaySolutions\Kernel\Cache\DynamoDbStore;
use PHPUnit\Framework\TestCase;

class CacheRedisDynamoDbLockRefreshTest extends TestCase
{
    public function testRefreshIsConditionedOnTheOwner(): void
    {
        [$store, $client] = $this->store();

        $this->assertTrue($store->restoreLock('job', 'owner-a')->refresh(60));

        $request = $client->requests[0];
        $this->assertStringContainsString('#value = :owner', $request['ConditionExpression']);
        $this->assertSame(['S' => \serialize('owner-a')], $request['ExpressionAttributeValues'][':owner']);
        $this->assertSame('value', $request['ExpressionAttributeNames']['#value']);
    }

    public function testRefreshWithZeroSecondsKeepsTheLock(): void
    {
        [$store, $client] = $this->store();

        $store->lock('job', 0, 'owner-a')->refresh();
        $store->lock('job', 10, 'owner-a')->refresh(0);

        foreach ($client->requests as $request) {
            $expiresAt = (int)\current($request['ExpressionAttributeValues'][':expires_at'] ?? ['N' => '0']);
            $this->assertGreaterThan(\time() + 3600, $expiresAt);
        }

        $this->assertCount(2, $client->requests);
    }

    private function store(): array
    {
        $client = new class {
            public array $requests = [];

            public function updateItem(array $request): array
            {
                $this->requests[] = $request;

                return [];
            }
        };
        $store = (new \ReflectionClass(DynamoDbStore::class))->newInstanceWithoutConstructor();
        $properties = [
            'dynamo' => $client,
            'table' => 'cache',
            'keyAttribute' => 'key',
            'valueAttribute' => 'value',
            'expirationAttribute' => 'expires_at',
            'prefix' => '',
        ];

        foreach ($properties as $name => $value) {
            (new \ReflectionProperty($store, $name))->setValue($store, $value);
        }

        return [$store, $client];
    }
}
