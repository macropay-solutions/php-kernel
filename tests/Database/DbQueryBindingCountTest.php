<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use InvalidArgumentException;
use MacropaySolutions\Kernel\Database\MySqlConnection;
use MacropaySolutions\Kernel\Database\Query\Builder;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Database\SqlServerConnection;
use PDO;
use PHPUnit\Framework\TestCase;

class DbQueryBindingCountTest extends TestCase
{
    public function testSqliteJsonContainsWithArrayKeepsTheTenantFilter(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection = new SQLiteConnection($pdo, config: ['name' => 'sqlite']);
        $pdo->exec('create table posts (id integer primary key, tags text, tenant_id integer)');
        $pdo->exec("insert into posts values (1, '[\"a\", 2]', 1), (2, '[\"a\", 2]', 2), (3, '[\"a\"]', 1)");

        $query = $connection->table('posts')->whereJsonContains('tags', ['a', 2])->where('tenant_id', 1);

        $this->assertPlaceholdersMatchBindings($query);
        $this->assertSame([1], $query->pluck('id')->all());
        $this->assertSame(
            [2, 3],
            $connection->table('posts')->whereJsonDoesntContain('tags', [2])->orWhere('id', 2)->orderBy('id')
                ->pluck('id')->all()
        );
    }

    public function testSqlServerJsonContainsWithArrayBindsEachElement(): void
    {
        $connection = new SqlServerConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlsrv']);

        $query = $connection->table('posts')->whereJsonContains('tags', ['a', true])->where('tenant_id', 1);

        $this->assertPlaceholdersMatchBindings($query);
        $this->assertSame(['a', 'true', 1], $query->getBindings());
    }

    public function testFullTextWithArrayBindsOneValue(): void
    {
        $connection = new MySqlConnection(new PDO('sqlite::memory:'), config: ['name' => 'mysql']);

        $query = $connection->table('posts')->whereFullText('body', ['x', 2])->where('tenant_id', 1);

        $this->assertPlaceholdersMatchBindings($query);
        $this->assertSame(['x', 1], $query->getBindings());
    }

    public function testWhereBetweenWithOneValueThrows(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);

        $this->expectException(InvalidArgumentException::class);

        $connection->table('posts')->whereBetween('id', [99]);
    }

    public function testHavingBetweenWithOneValueThrows(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);

        $this->expectException(InvalidArgumentException::class);

        $connection->table('posts')->groupBy('id')->havingBetween('id', [99]);
    }

    public function testWhereBetweenWithTwoValuesStillWorks(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);

        $query = $connection->table('posts')->whereBetween('id', [1, 5]);

        $this->assertSame('select * from "posts" where "id" between ? and ?', $query->toSql());
        $this->assertSame([1, 5], $query->getBindings());
    }

    private function assertPlaceholdersMatchBindings(Builder $query): void
    {
        $this->assertSame(
            \preg_match_all('/(?<!\?)\?(?!\?)/', $query->toSql()),
            \count($query->getBindings()),
            $query->toSql()
        );
    }
}
