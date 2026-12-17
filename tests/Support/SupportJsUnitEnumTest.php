<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use MacropaySolutions\Kernel\Support\Js;
use PHPUnit\Framework\TestCase;

enum SupportJsPlainEnum
{
    case Draft;
}

enum SupportJsBackedEnum: string
{
    case Draft = '</script>';
}

class SupportJsUnitEnumTest extends TestCase
{
    public function testPlainEnumIsEncodedByName(): void
    {
        $this->assertSame("'Draft'", (string)Js::from(SupportJsPlainEnum::Draft));
    }

    public function testBackedEnumIsEncodedByValue(): void
    {
        $this->assertSame("'\\u003C\\/script\\u003E'", (string)Js::from(SupportJsBackedEnum::Draft));
    }
}
