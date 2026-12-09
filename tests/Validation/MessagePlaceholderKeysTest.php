<?php

namespace MacropaySolutions\Kernel\Tests\Validation;

use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Placeholders inside a client array key were expanded again by every later replacement, so a small request could
 * build a message of many megabytes.
 */
class MessagePlaceholderKeysTest extends TestCase
{
    public function testPlaceholdersInAKeyAreKeptLiterally(): void
    {
        $message = $this->firstMessage(
            ':attribute (:Attribute) must be an integer, :input given.',
            'integer',
            ['items' => [':ATTRIBUTE:Attribute:input' => ['qty' => 'x']]]
        );

        $this->assertSame(
            'items.:ATTRIBUTE:Attribute:input.qty (Items.:ATTRIBUTE:Attribute:input.qty) must be an integer, x given.',
            $message
        );
    }

    public function testRuleReplacementsDoNotExpandTheKey(): void
    {
        $this->assertSame(
            'items.:max.qty must not be greater than 4 characters.',
            $this->firstMessage(
                ':attribute must not be greater than :max characters.',
                'max:4',
                ['items' => [':max' => ['qty' => 'abcde']]],
                'max.string'
            )
        );
    }

    public function testMessageGrowsLinearlyWithTheKey(): void
    {
        $key = \str_repeat(':ATTRIBUTE:Attribute:input', 200);
        $message = $this->firstMessage(
            'The :attribute :ATTRIBUTE :Attribute :input must be an integer.',
            'integer',
            ['items' => [$key => ['qty' => 'x' . $key]]]
        );

        $this->assertLessThan(30 * \strlen($key), \strlen($message));
    }

    public function testPositionInACustomAttributeNameStillWorks(): void
    {
        $translator = new Translator(new ArrayLoader(), 'en');
        $translator->addLines(['validation.integer' => ':attribute must be an integer.'], 'en');
        $validator = new Validator(
            $translator,
            ['items' => [['qty' => 1], ['qty' => 'x']]],
            ['items.*.qty' => 'integer'],
            [],
            ['items.*.qty' => 'item #:position quantity']
        );

        $this->assertTrue($validator->fails());
        $this->assertSame('item #2 quantity must be an integer.', $validator->errors()->first('items.1.qty'));
    }

    private function firstMessage(string $line, string $rule, array $data, ?string $key = null): string
    {
        $translator = new Translator(new ArrayLoader(), 'en');
        $translator->addLines(['validation.' . ($key ?? $rule) => $line], 'en');
        $validator = new Validator($translator, $data, ['items.*.qty' => $rule]);
        $validator->fails();

        return (string)$validator->errors()->first();
    }
}
