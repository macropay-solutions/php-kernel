<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use MacropaySolutions\Kernel\Support\Str;
use PHPUnit\Framework\TestCase;

class SupportStrExcerptNewlineTest extends TestCase
{
    public function testPhraseAfterNewlineIsFound(): void
    {
        $this->assertSame('...is my na...', Str::excerpt("first line\nThis is my name", 'my', ['radius' => 3]));
        $this->assertSame("my\nne...", Str::excerpt("my\nnext line", 'my', ['radius' => 3]));
    }

    public function testSingleLineAndInvalidInputAreUnchanged(): void
    {
        $this->assertSame('...is my na...', Str::excerpt('This is my name', 'my', ['radius' => 3]));
        $this->assertNull(Str::excerpt('This is my name', 'zz'));
        $this->assertNull(Str::excerpt("a \xff my", 'my'));
    }
}
