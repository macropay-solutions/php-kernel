<?php

namespace MacropaySolutions\Kernel\Tests\Hashing;

use InvalidArgumentException;
use MacropaySolutions\Kernel\Hashing\BcryptHasher;
use PHPUnit\Framework\TestCase;

class HashingBcryptLimitTest extends TestCase
{
    public function testMakeRejectsValuesLongerThanTheLimit(): void
    {
        $hasher = new BcryptHasher(['rounds' => 4, 'limit' => 72]);

        $this->expectException(InvalidArgumentException::class);

        $hasher->make(\str_repeat('a', 73));
    }

    public function testMakeAcceptsValuesUpToTheLimitAndCheckIsUnchanged(): void
    {
        $hasher = new BcryptHasher(['rounds' => 4, 'limit' => 72]);
        $hash = $hasher->make(\str_repeat('a', 72));

        $this->assertTrue($hasher->check(\str_repeat('a', 72), $hash));
        $this->assertTrue($hasher->check(\str_repeat('a', 73), $hash));
    }

    public function testNoLimitByDefault(): void
    {
        $hasher = new BcryptHasher(['rounds' => 4]);

        $this->assertTrue($hasher->check(\str_repeat('a', 100), $hasher->make(\str_repeat('a', 100))));
    }
}
