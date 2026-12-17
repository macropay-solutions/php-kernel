<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use MacropaySolutions\Kernel\Support\Str;
use PHPUnit\Framework\TestCase;

class SupportStrFinishStartTest extends TestCase
{
    public function testValidInputIsUnchanged(): void
    {
        $this->assertSame('abbc/', Str::finish('abbc', '/'));
        $this->assertSame('abbc/', Str::finish('abbc///', '/'));
        $this->assertSame('ăb//', Str::finish('ăb////', '//'));
        $this->assertSame('/abbc', Str::start('///abbc', '/'));
        $this->assertSame('ăb', Str::start('ăb', ''));
        $this->assertSame('ăb', Str::finish('ăb', ''));
    }

    public function testInvalidUtf8IsKept(): void
    {
        $this->assertSame("/var/www/app\xff/", Str::finish("/var/www/app\xff", '/'));
        $this->assertSame("/users/1\xff", Str::start("users/1\xff", '/'));
    }

    public function testLongInputIsLinearAndKept(): void
    {
        $value = \str_repeat('a', 300000) . 'b';
        $start = \microtime(true);

        $this->assertTrue($value . 'a' === Str::finish($value, 'a'));
        $this->assertTrue(\strrev($value) === Str::start(\strrev($value), 'b'));
        $this->assertLessThan(1.0, \microtime(true) - $start);
    }
}
