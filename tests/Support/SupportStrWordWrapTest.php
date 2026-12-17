<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use MacropaySolutions\Kernel\Support\Str;
use PHPUnit\Framework\TestCase;

class SupportStrWordWrapTest extends TestCase
{
    public function testMultibyteRespectsExistingLineBreaksLikeAscii(): void
    {
        $this->assertSame(\wordwrap("aaaa\nbbbb cccc", 10), Str::wordWrap("aaaa\nbbbb cccc", 10));
        $this->assertSame("aaaé\nbbbb cccc", Str::wordWrap("aaaé\nbbbb cccc", 10));
        $this->assertSame('aé<br>bb cc<br>dd', Str::wordWrap('aé<br>bb cc dd', 6, '<br>'));
        $this->assertSame('é¶ab¶cd', Str::wordWrap('é ab cd', 3, '¶'));
    }

    public function testNulBytesDoNotSlowDownWrapping(): void
    {
        $value = \str_repeat("\0", 100000) . 'é';
        $start = \microtime(true);

        $this->assertTrue($value === Str::wordWrap($value, 10));
        $this->assertLessThan(1.0, \microtime(true) - $start);
    }
}
