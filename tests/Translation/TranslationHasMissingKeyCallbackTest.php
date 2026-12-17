<?php

namespace MacropaySolutions\Kernel\Tests\Translation;

use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use PHPUnit\Framework\TestCase;

class TranslationHasMissingKeyCallbackTest extends TestCase
{
    public function testHasDoesNotUseTheMissingKeyCallback(): void
    {
        $loader = new ArrayLoader();
        $loader->addMessages('en', 'fruit', ['apples' => 'one apple|many apples']);

        $translator = new Translator($loader, 'ro');
        $translator->setFallback('en');

        $calls = 0;
        $translator->handleMissingKeysUsing(static function (string $key) use (&$calls): string {
            $calls++;

            return '[missing] ' . $key;
        });

        $this->assertFalse($translator->has('fruit.pears'));
        $this->assertFalse($translator->hasForLocale('fruit.apples', 'ro'));
        $this->assertTrue($translator->has('fruit.apples'));
        $this->assertSame(0, $calls);
        $this->assertSame('many apples', $translator->choice('fruit.apples', 20));
        $this->assertSame('[missing] fruit.pears', $translator->get('fruit.pears'));
        $this->assertSame(1, $calls);
    }
}
