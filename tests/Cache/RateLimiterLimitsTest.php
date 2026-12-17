<?php

namespace MacropaySolutions\Kernel\Tests\Cache;

use MacropaySolutions\Kernel\Cache\ArrayStore;
use MacropaySolutions\Kernel\Cache\RateLimiter;
use MacropaySolutions\Kernel\Cache\RateLimiting\Limit;
use MacropaySolutions\Kernel\Cache\Repository;
use PHPUnit\Framework\TestCase;

/**
 * Limits of one named limiter with the same key shared one counter, and remaining() went below zero.
 */
class RateLimiterLimitsTest extends TestCase
{
    public function testLimitsWithTheSameKeyGetTheirOwnCounters(): void
    {
        $limiter = new RateLimiter(new Repository(new ArrayStore()));
        $limiter->for('api', static fn(string $user): array => [
            Limit::perMinute(10)->by($user),
            Limit::perDay(100)->by($user),
            Limit::perHour(50)->by('ip'),
        ]);

        $keys = \array_map(static fn(Limit $limit): string => $limit->key, $limiter->limiter('api')('u1'));

        $this->assertSame(['u1:attempts:10:decay:1', 'u1:attempts:100:decay:1440', 'ip'], $keys);
    }

    public function testOtherLimitersAreReturnedAsTheyAre(): void
    {
        $limiter = new RateLimiter(new Repository(new ArrayStore()));
        $limiter->for('one', static fn(): Limit => Limit::perMinute(5)->by('k'));

        $this->assertSame('k', $limiter->limiter('one')()->key);
        $this->assertNull($limiter->limiter('missing'));
    }

    public function testRemainingIsNeverNegative(): void
    {
        $limiter = new RateLimiter(new Repository(new ArrayStore()));

        foreach (\range(1, 3) as $ignored) {
            $limiter->hit('key');
        }

        $this->assertSame(0, $limiter->remaining('key', 2));
        $this->assertSame(0, $limiter->retriesLeft('key', 2));
        $this->assertSame(2, $limiter->remaining('key', 5));
    }
}
