<?php

namespace MacropaySolutions\Kernel\Tests\Bus;

use MacropaySolutions\Kernel\Bus\UniqueLock;
use PHPUnit\Framework\TestCase;

class BusUniqueLockKeySeparatorTest extends TestCase
{
    public function testAUniqueIdCannotTakeTheLockOfAnotherJobClass(): void
    {
        $reminder = new BusUniqueSendInviteReminder('42');
        $invite = new BusUniqueSendInvite('Reminder42');

        $this->assertNotSame(UniqueLock::getKey($reminder), UniqueLock::getKey($invite));
        $this->assertSame(
            'framework_unique_job:' . BusUniqueSendInviteReminder::class . ':42',
            UniqueLock::getKey($reminder)
        );
    }
}

class BusUniqueSendInvite
{
    public function __construct(public string $uniqueId)
    {
    }
}

class BusUniqueSendInviteReminder
{
    public function __construct(public string $uniqueId)
    {
    }
}
