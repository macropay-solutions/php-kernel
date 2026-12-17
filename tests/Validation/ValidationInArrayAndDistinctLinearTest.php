<?php

namespace MacropaySolutions\Kernel\Tests\Validation;

use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

class ValidationInArrayAndDistinctLinearTest extends TestCase
{
    public function testInArrayIsLinearOnLargeArrays(): void
    {
        $values = \array_map('strval', \range(1, 5000));
        $start = \hrtime(true);

        $this->assertTrue($this->validator(['a' => $values, 'b' => $values], ['a.*' => 'in_array:b.*'])->passes());
        $this->assertLessThan(1500, (\hrtime(true) - $start) / 1e6);
    }

    public function testInArrayKeepsItsComparisons(): void
    {
        $data = ['b' => ['10', 1, true, null, []]];

        foreach (['10', 10, '1', 1, true, null, []] as $value) {
            $this->assertTrue($this->validator($data + ['a' => [$value]], ['a.*' => 'in_array:b.*'])->passes());
        }

        foreach (['1e1', '010', 10.5, '', false] as $value) {
            $this->assertFalse($this->validator($data + ['a' => [$value]], ['a.*' => 'in_array:b.*'])->passes());
        }
    }

    public function testDistinctIsLinearWithManyEmptyArrays(): void
    {
        $values = \array_merge(\array_map('strval', \range(1, 8000)), \array_fill(0, 8000, []));
        $start = \hrtime(true);

        $validator = $this->validator(['a' => $values], ['a.*' => 'distinct']);

        $this->assertSame(8000, $validator->errors()->count());
        $this->assertLessThan(1500, (\hrtime(true) - $start) / 1e6);
    }

    public function testDistinctStillFindsEqualEmptyArraysAndFalsyValues(): void
    {
        $validator = $this->validator(['a' => ['x', [], 'y', []]], ['a.*' => 'distinct']);
        $this->assertSame(['a.1', 'a.3'], $validator->errors()->keys());

        $withFalse = $this->validator(['a' => ['x', [], false]], ['a.*' => 'distinct']);
        $this->assertSame(['a.1', 'a.2'], $withFalse->errors()->keys());

        $this->assertTrue($this->validator(['a' => ['x', [], 'y']], ['a.*' => 'distinct'])->passes());
    }

    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
