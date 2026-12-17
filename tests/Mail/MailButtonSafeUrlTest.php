<?php

namespace MacropaySolutions\Kernel\Tests\Mail;

use MacropaySolutions\Kernel\Mail\Markdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MailButtonSafeUrlTest extends TestCase
{
    public static function urls(): array
    {
        return [
            ['https://shop.example/a?b=c', 'https://shop.example/a?b=c'],
            ['HTTP://shop.example', 'HTTP://shop.example'],
            ['mailto:help@shop.example', 'mailto:help@shop.example'],
            ['/orders/1', '/orders/1'],
            ['orders/1?at=10:30', 'orders/1?at=10:30'],
            ['//shop.example/x', '//shop.example/x'],
            ['javascript:alert(1)', '#'],
            [' JavaScript:alert(1)', '#'],
            ["java\tscript:alert(1)", '#'],
            ['javascript&colon;alert(1)', '#'],
            ['data:text/html;base64,PHNjcmlwdD4=', '#'],
            ['vbscript:x', '#'],
        ];
    }

    #[DataProvider('urls')]
    public function testOnlyHttpMailtoAndRelativeUrlsAreKept(string $url, string $expected): void
    {
        $this->assertSame($expected, Markdown::safeUrl($url));
    }

    public function testTheButtonTemplateUsesTheSafeUrl(): void
    {
        $template = \file_get_contents(\dirname(__DIR__, 2) . '/kernel/Mail/resources/views/html/button.template.php');

        $this->assertStringContainsString(
            'href="{{ MacropaySolutions\Kernel\Mail\Markdown::safeUrl($url) }}"',
            $template
        );
    }
}
