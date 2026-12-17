<?php

namespace MacropaySolutions\Kernel\Tests\Translation;

use MacropaySolutions\Kernel\Translation\MessageSelector;
use PHPUnit\Framework\TestCase;

class TranslationPluralCountCastTest extends TestCase
{
    public function testANonIntegerCountDoesNotBreakPluralRules(): void
    {
        $selector = new MessageSelector();

        \set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });

        try {
            $this->assertSame('many', $selector->choose('one|few|many', 'abc', 'ru'));
            $this->assertSame('one', $selector->choose('one|few|many', 1.5, 'ru'));
            $this->assertSame('few', $selector->choose('one|few|many', '22', 'ru'));
            $this->assertSame('few', $selector->choose('one|few|many', 3, 'pl'));
        } finally {
            \restore_error_handler();
        }
    }
}
