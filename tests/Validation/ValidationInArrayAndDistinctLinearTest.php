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
        $this->assertLinear(function (int $count): void {
            $values = \array_map('strval', \range(1, $count));

            $this->assertTrue($this->validator(['a' => $values, 'b' => $values], ['a.*' => 'in_array:b.*'])->passes());
        });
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
        $this->assertLinear(function (int $count): void {
            $values = \array_merge(\array_map('strval', \range(1, $count)), \array_fill(0, $count, []));

            $this->assertSame($count, $this->validator(['a' => $values], ['a.*' => 'distinct'])->errors()->count());
        });
    }

    public function testDistinctStillFindsEqualEmptyArraysAndFalsyValues(): void
    {
        $validator = $this->validator(['a' => ['x', [], 'y', []]], ['a.*' => 'distinct']);
        $this->assertSame(['a.1', 'a.3'], $validator->errors()->keys());

        $withFalse = $this->validator(['a' => ['x', [], false]], ['a.*' => 'distinct']);
        $this->assertSame(['a.1', 'a.2'], $withFalse->errors()->keys());

        $this->assertTrue($this->validator(['a' => ['x', [], 'y']], ['a.*' => 'distinct'])->passes());
    }

    private function assertLinear(\Closure $run): void
    {
        $run(500);

        $this->assertLessThan(3, $this->fastest($run, 4000) / $this->fastest($run, 2000));
    }

    private function fastest(\Closure $run, int $count): float
    {
        $times = [];

        foreach ([1, 2, 3] as $ignored) {
            $start = \hrtime(true);
            $run($count);
            $times[] = \hrtime(true) - $start;
        }

        return (float)\min($times);
    }

    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
