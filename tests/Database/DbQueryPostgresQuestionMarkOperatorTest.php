<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\PostgresConnection;
use MacropaySolutions\Kernel\Database\Query\Builder;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DbQueryPostgresQuestionMarkOperatorTest extends TestCase
{
    public static function queries(): array
    {
        return [
            'whereColumn' => [static fn(Builder $q) => $q->whereColumn('a', '?', 'b'), '"a" ?? "b"'],
            'having' => [static fn(Builder $q) => $q->having('a', '?|', 'x'), '"a" ??| ?'],
            'whereDate' => [static fn(Builder $q) => $q->whereDate('a', '?', '2024-01-01'), '"a"::date ?? ?'],
            'whereDay' => [static fn(Builder $q) => $q->whereDay('a', '?&', 1), 'extract(day from "a") ??& ?'],
            'whereJsonLength' => [
                static fn(Builder $q) => $q->whereJsonLength('a->b', '?', 1),
                'jsonb_array_length(("a"->\'b\')::jsonb) ?? ?',
            ],
            'whereRowValues' => [static fn(Builder $q) => $q->whereRowValues(['a'], '?', [1]), '("a") ?? (?)'],
        ];
    }

    #[DataProvider('queries')]
    public function testQuestionMarkOperatorsAreEscaped(\Closure $build, string $expected): void
    {
        $connection = new PostgresConnection(new PDO('sqlite::memory:'), config: ['name' => 'pgsql']);
        $query = $build($connection->table('t'))->where('tenant_id', 1);
        $sql = $query->toSql();

        $this->assertStringContainsString($expected, $sql);
        $this->assertSame(\count($query->getBindings()), \preg_match_all('/(?<!\?)\?(?!\?)/', $sql), $sql);
    }
}
