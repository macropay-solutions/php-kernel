<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\SqlServerConnection;
use PDO;
use PHPUnit\Framework\TestCase;

class DbQuerySqlServerTableFunctionTest extends TestCase
{
    private SqlServerConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new SqlServerConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlsrv']);
    }

    public function testTableNameCannotLeaveTheBrackets(): void
    {
        $this->assertSame(
            'select * from [t(1)) x; drop table users;--)]',
            $this->connection->table('t(1)) x; drop table users;--)')->toSql()
        );
    }

    public function testTableValuedFunctionWithPlainArgumentsIsStillCompiled(): void
    {
        $this->assertSame(
            "select * from [dbo].[func](1, 'a', @p)",
            $this->connection->table("dbo.func(1, 'a', @p)")->toSql()
        );
        $this->assertSame('select * from [func]()', $this->connection->table('func()')->toSql());
    }
}
