<?php

namespace MacropaySolutions\Kernel\Tests\Validation;

use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * in, not_in, decimal, email and distinct against inputs that bypassed them or used up the CPU.
 */
class RuleBypassAndDosTest extends TestCase
{
    public function testInComparesTheStringsStrictly(): void
    {
        foreach (['1e1', '10.0', '010', ' 10', "10\n", '+10'] as $value) {
            $this->assertFalse($this->validator(['a' => $value], ['a' => 'in:10'])->passes());
        }

        $this->assertTrue($this->validator(['a' => '10'], ['a' => 'in:10'])->passes());
        $this->assertTrue($this->validator(['a' => 10], ['a' => 'in:10'])->passes());
        $this->assertTrue($this->validator(['a' => ['x', 'y']], ['a' => 'array|in:x,y'])->passes());
        $this->assertFalse($this->validator(['a' => new \stdClass()], ['a' => 'in:x'])->passes());
    }

    public function testNotInRejectsTheNumericallyEqualSpellingsAndListedArrayElements(): void
    {
        foreach (['1', 1, 1.0, true, '+1', '01', '1.0', '1e0', ' 1', "1\n"] as $value) {
            $this->assertFalse($this->validator(['a' => $value], ['a' => 'not_in:1'])->passes());
        }

        $this->assertFalse($this->validator(['a' => ['2', '1']], ['a' => 'not_in:1'])->passes());
        $this->assertTrue($this->validator(['a' => ['2', '3']], ['a' => 'not_in:1'])->passes());
        $this->assertTrue($this->validator(['a' => '2'], ['a' => 'not_in:1'])->passes());
        $this->assertTrue($this->validator(['a' => 'abc'], ['a' => 'not_in:1,x'])->passes());
    }

    public function testDecimalDoesNotBacktrackOnLongNumbers(): void
    {
        $start = \hrtime(true);

        $this->assertFalse(
            $this->validator(['a' => \str_repeat('1', 100000) . 'e5'], ['a' => 'decimal:0,2'])->passes()
        );
        $this->assertLessThan(1000, (\hrtime(true) - $start) / 1e6);

        $this->assertTrue($this->validator(['a' => '1.25'], ['a' => 'decimal:2'])->passes());
        $this->assertTrue($this->validator(['a' => '-1.5'], ['a' => 'decimal:0,2'])->passes());
        $this->assertFalse($this->validator(['a' => '1.255'], ['a' => 'decimal:0,2'])->passes());
    }

    public function testEmailLongerThanRfc5321IsRejectedBeforeParsing(): void
    {
        $start = \hrtime(true);

        $this->assertFalse(
            $this->validator(['a' => 'a@' . \str_repeat('é', 200000) . '.com'], ['a' => 'email'])->passes()
        );
        $this->assertLessThan(500, (\hrtime(true) - $start) / 1e6);

        $this->assertFalse(
            $this->validator(['a' => \str_repeat('a', 64) . '@' . \str_repeat('b', 189) . '.com'], ['a' => 'email'])
                ->passes()
        );
        $this->assertTrue($this->validator(['a' => 'ana@example.com'], ['a' => 'email'])->passes());
    }

    public function testDistinctChecksKeysThatAreNotValidUtf8(): void
    {
        $this->assertFalse(
            $this->validator(['foo' => ["\xFF" => 'bar', "\xFE" => 'bar']], ['foo.*' => 'distinct'])->passes()
        );
    }

    public function testDistinctChecksEmptyKeys(): void
    {
        $this->assertFalse(
            $this->validator(
                ['foo' => ['' => ['bar' => ['a' => 'baz', 'b' => 'baz']]]],
                ['foo.*.bar.*' => 'distinct']
            )->passes()
        );
    }

    public function testDistinctIgnoreCaseComparesInvalidUtf8WithoutIgnoringTheOthers(): void
    {
        $validator = $this->validator(['foo' => ["\xFF", 'bar', 'BAR']], ['foo.*' => 'distinct:ignore_case']);

        $this->assertFalse($validator->passes());
        $this->assertSame(['foo.1', 'foo.2'], $validator->errors()->keys());
    }

    public function testDistinctKeepsItsComparisons(): void
    {
        $loose = $this->validator(['foo' => ['bar', 1, '1.0', '-0', 0.0]], ['foo.*' => 'distinct']);
        $this->assertFalse($loose->passes());
        $this->assertSame(['foo.1', 'foo.2', 'foo.3', 'foo.4'], $loose->errors()->keys());

        $withBool = $this->validator(['foo' => ['bar', 'baz', true]], ['foo.*' => 'distinct']);
        $this->assertFalse($withBool->passes());
        $this->assertSame(['foo.0', 'foo.1', 'foo.2'], $withBool->errors()->keys());

        $this->assertTrue($this->validator(['foo' => ['0100', '100']], ['foo.*' => 'distinct:strict'])->passes());
        $this->assertFalse($this->validator(['foo' => [0.0, -0.0]], ['foo.*' => 'distinct:strict'])->passes());

        $ignoreCase = $this->validator(['foo' => ['bar', "\u{212A}", 'k']], ['foo.*' => 'distinct:ignore_case']);
        $this->assertFalse($ignoreCase->passes());
        $this->assertSame(['foo.1', 'foo.2'], $ignoreCase->errors()->keys());

        $this->assertTrue($this->validator(['foo' => ['a', 'b', 'c']], ['foo.*' => 'distinct:ignore_case'])->passes());

        // other scalars are compared as strings under ignore_case
        $this->assertTrue($this->validator(['foo' => [true, 'abc']], ['foo.*' => 'distinct:ignore_case'])->passes());
        $this->assertTrue($this->validator(['foo' => [1, '01']], ['foo.*' => 'distinct:ignore_case'])->passes());
        $this->assertFalse($this->validator(['foo' => [true, '1']], ['foo.*' => 'distinct:ignore_case'])->passes());
    }

    public function testDistinctIsLinearOnLargeArrays(): void
    {
        $values = \array_map('strval', \range(1, 20000));

        foreach (['distinct', 'distinct:strict', 'distinct:ignore_case'] as $rule) {
            $start = \hrtime(true);

            $this->assertTrue($this->validator(['foo' => $values], ['foo.*' => $rule])->passes());
            $this->assertLessThan(3000, (\hrtime(true) - $start) / 1e6);
        }
    }

    public function testWildcardRulesApplyToEmptyKeysAndMissingMarkers(): void
    {
        $this->assertFalse(
            $this->validator(['items' => ['' => ['name' => 123]]], ['items.*.name' => 'string'])->passes()
        );
        $this->assertFalse($this->validator(['items' => ['' => 'no']], ['items.*' => 'array'])->passes());
        $this->assertFalse(
            $this->validator(['profile' => ['age' => '__missing__']], ['profile.age' => 'sometimes|integer'])->passes()
        );
        $this->assertFalse(
            $this->validator(['items' => [['q' => '__missing__']]], ['items.*.q' => 'sometimes|integer'])->passes()
        );
    }

    public function testUrlHexColorAndDecimalRejectATrailingNewline(): void
    {
        foreach (['url' => 'https://a.example', 'hex_color' => '#fff', 'decimal:1' => '1.5'] as $rule => $value) {
            $this->assertTrue($this->validator(['a' => $value], ['a' => $rule])->passes());
            $this->assertFalse($this->validator(['a' => $value . "\n"], ['a' => $rule])->passes());
        }

        $this->assertFalse($this->validator(['a' => ['#fff']], ['a' => 'hex_color'])->passes());
    }

    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
