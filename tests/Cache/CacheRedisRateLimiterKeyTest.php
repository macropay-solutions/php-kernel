<?php

namespace MacropaySolutions\Kernel\Tests\Cache;

use MacropaySolutions\Kernel\Cache\ArrayStore;
use MacropaySolutions\Kernel\Cache\RateLimiter;
use MacropaySolutions\Kernel\Cache\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CacheRedisRateLimiterKeyTest extends TestCase
{
    public static function keys(): array
    {
        return [["o'brien@example.com|1.2.3.4"], ["\u{bd}-limit"], ['plain-key']];
    }

    #[DataProvider('keys')]
    public function testRemainingAndClearUseTheKeyHitUses(string $key): void
    {
        $limiter = new RateLimiter(new Repository(new ArrayStore()));

        for ($i = 0; $i < 3; $i++) {
            $limiter->hit($key, 60);
        }

        $this->assertSame(2, $limiter->remaining($key, 5));
        $this->assertTrue($limiter->tooManyAttempts($key, 3));

        $limiter->clear($key);

        $this->assertSame(0, (int)$limiter->attempts($key));
        $this->assertSame(5, $limiter->remaining($key, 5));
        $this->assertFalse($limiter->tooManyAttempts($key, 3));
    }
}
