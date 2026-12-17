<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use InvalidArgumentException;
use MacropaySolutions\Kernel\Support\Arr;
use MacropaySolutions\Kernel\Support\Collection;
use MacropaySolutions\Kernel\Support\LazyCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CollectionsReviewFixesTest extends TestCase
{
    public function testValueReturnsTheValueOfTheFirstItemHavingTheKey(): void
    {
        $items = [['b' => 1], ['a' => 0], ['a' => 5]];

        $this->assertSame(0, (new Collection($items))->value('a'));
        $this->assertSame(0, (new LazyCollection($items))->value('a'));
        $this->assertNull((new Collection([['a' => null], ['a' => 2]]))->value('a', 'd'));
        $this->assertSame('', (new Collection([['a' => ''], ['a' => 'x']]))->value('a'));
        $this->assertSame('d', (new Collection([['b' => 1]]))->value('a', 'd'));
        $this->assertSame('d', (new Collection([['b' => 1]]))->value('a', static fn() => 'd'));
        $this->assertSame(3, (new Collection([['a' => ['b' => 0]], ['a' => ['c' => 3]]]))->value('a.c'));
        $this->assertSame('d', (new Collection())->value('a', 'd'));
    }

    public function testArrRandomRejectsNegativeCount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Arr::random([1, 2, 3], -1);
    }

    public function testCollectionRandomRejectsNegativeCount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Collection([1, 2, 3]))->random(-2);
    }

    public static function invalidCountCalls(): array
    {
        return [
            'split 0' => [static fn() => (new Collection([1, 2]))->split(0)],
            'split -1' => [static fn() => (new Collection([1, 2]))->split(-1)],
            'splitIn 0' => [static fn() => (new Collection([1, 2]))->splitIn(0)],
            'nth 0' => [static fn() => (new Collection([1, 2]))->nth(0)],
            'nth -1' => [static fn() => (new Collection([1, 2]))->nth(-1)],
            'lazy split 0' => [static fn() => (new LazyCollection([1, 2]))->split(0)],
            'lazy splitIn 0' => [static fn() => (new LazyCollection([1, 2]))->splitIn(0)],
            'lazy nth 0' => [static fn() => (new LazyCollection([1, 2]))->nth(0)],
        ];
    }

    #[DataProvider('invalidCountCalls')]
    public function testInvalidCountsThrowInvalidArgumentException(\Closure $call): void
    {
        $this->expectException(InvalidArgumentException::class);

        $call();
    }

    public function testValidCountsStillWork(): void
    {
        $this->assertSame([[1, 2], [3]], (new Collection([1, 2, 3]))->split(2)->toArray());
        $this->assertSame([[1, 2], [2 => 3]], (new Collection([1, 2, 3]))->splitIn(2)->toArray());
        $this->assertSame([1, 3], (new Collection([1, 2, 3]))->nth(2)->all());
        $this->assertSame([1, 3], (new LazyCollection([1, 2, 3]))->nth(2)->all());
        $this->assertSame([], Arr::random([1, 2], 0));
    }

    public function testDataSetWithManySegmentsUsesLinearMemory(): void
    {
        $depth = 5000;
        $key = \str_repeat('a.', $depth) . 'a';
        $target = [];

        \memory_reset_peak_usage();
        $before = \memory_get_usage();
        \data_set($target, $key, 1);

        $this->assertLessThan(64 * 1024 * 1024, \memory_get_peak_usage() - $before);
        $this->assertSame(1, Arr::get($target, $key));
    }

    public function testDataSetBehaviourIsUnchanged(): void
    {
        $data = ['a' => [['x' => 1], ['x' => 2]], 's' => 'scalar'];

        $this->assertSame(['a' => [['x' => 9], ['x' => 9]], 's' => 'scalar'], \data_set($data, 'a.*.x', 9));
        $this->assertSame('scalar', \data_fill($data, 's.t', 1)['s']);
        $this->assertSame(['t' => 1], \data_set($data, 's.t', 1)['s']);

        $object = new \stdClass();
        \data_set($object, 'p.q', 1);
        $this->assertSame(['q' => 1], $object->p);

        $null = null;
        $this->assertSame(['k' => ['m' => 2]], \data_set($null, ['k', 'm'], 2));
        $empty = null;
        $this->assertSame(['' => 3], \data_set($empty, [], 3));
    }
}
