<?php

namespace MacropaySolutions\Kernel\Tests\View;

use MacropaySolutions\Kernel\View\ComponentAttributeBag;
use PHPUnit\Framework\TestCase;

/**
 * A bag built from an array with client keys wrote the keys raw, and a " in a value was written as \" (not an
 * escape in HTML), so both could add markup.
 */
class ComponentAttributeBagOutputTest extends TestCase
{
    public function testInvalidAttributeNamesAreNotWritten(): void
    {
        $bag = new ComponentAttributeBag([
            'onmouseover=alert(1) x' => 1,
            'a"b' => 1,
            "a'b" => 1,
            'a>b' => 1,
            'a/b' => 1,
            "a\nb" => 1,
            'id' => 'x',
        ]);

        $this->assertSame('id="x"', (string)$bag);
    }

    public function testFrameworkAttributeNamesAreWritten(): void
    {
        $bag = new ComponentAttributeBag([
            '@click.prevent' => 'open = !open',
            ':class' => '{x: y}',
            'wire:model.live' => 'q',
            'x-data' => true,
            'disabled' => true,
            'data-id' => 7,
        ]);

        $this->assertSame(
            '@click.prevent="open = !open" :class="{x: y}" wire:model.live="q" x-data="" disabled="disabled"'
            . ' data-id="7"',
            (string)$bag
        );
    }

    public function testAQuoteInAValueDoesNotCloseTheAttribute(): void
    {
        $this->assertSame(
            'title="x&quot; onclick=&quot;alert(1)" class="a&amp;b"',
            (string)new ComponentAttributeBag(['title' => 'x" onclick="alert(1)', 'class' => 'a&amp;b'])
        );
    }
}
