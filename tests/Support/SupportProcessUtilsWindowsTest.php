<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use InvalidArgumentException;
use MacropaySolutions\Kernel\Support\ProcessUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SupportProcessUtilsWindowsTest extends TestCase
{
    public static function windowsArguments(): array
    {
        return [
            'quotes cannot reach cmd operators' => ['" & calc.exe & "', '""" & calc.exe & """'],
            'backslashes before a quote are doubled' => ['a\\\\" b', '"a\\\\\\\\"" b"'],
            'percent is not expanded' => ['x%PATH%y', '"x"^%"PATH"^%"y"'],
            'exclamation is not expanded' => ['!x!', '""^!"x"^!""'],
            'caret is kept' => ['a^b', '"a"^^"b"'],
            'trailing backslashes before closing quote' => ['C:\\my dir\\', '"C:\\my dir\\\\"'],
            'plain argument' => ['plain', 'plain'],
            'empty argument' => ['', '""'],
        ];
    }

    #[DataProvider('windowsArguments')]
    public function testWindowsEscaping(string $argument, string $expected): void
    {
        $this->assertSame($expected, $this->windows($argument));
    }

    public function testWindowsRejectsLineBreaks(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->windows("a\nb");
    }

    public function testPosixEscaping(): void
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('POSIX only.');
        }

        $this->assertSame("'a'\\''b'", ProcessUtils::escapeArgument("a'b"));
    }

    private function windows(string $argument): string
    {
        $utils = new class () extends ProcessUtils {
            public static function windows(string $argument): string
            {
                return static::escapeWindowsArgument($argument);
            }
        };

        return $utils::windows($argument);
    }
}
