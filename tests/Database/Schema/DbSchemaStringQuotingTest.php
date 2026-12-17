<?php

namespace MacropaySolutions\Kernel\Tests\Database\Schema;

use MacropaySolutions\Kernel\Database\Connection;
use MacropaySolutions\Kernel\Database\MySqlConnection;
use MacropaySolutions\Kernel\Database\PostgresConnection;
use MacropaySolutions\Kernel\Database\Schema\Blueprint;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Database\SqlServerConnection;
use PHPUnit\Framework\TestCase;

class DbSchemaStringQuotingTest extends TestCase
{
    private function connection(string $class): Connection
    {
        $connection = new $class(static fn() => null, 'db', '', ['database' => 'db']);
        $connection->useDefaultSchemaGrammar();

        return $connection;
    }

    private function sqlite(): SQLiteConnection
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec("create table users (id integer, secret text); insert into users values (1, 'TOPSECRET')");

        return new SQLiteConnection($pdo, ':memory:', '', ['database' => ':memory:']);
    }

    private function toSql(Connection $connection, string $table, \Closure $callback, bool $create = true): array
    {
        $blueprint = new Blueprint($table);

        if ($create) {
            $blueprint->create();
        }

        $callback($blueprint);

        return $blueprint->toSql($connection, $connection->getSchemaGrammar());
    }

    public function testSqliteColumnListingCannotBeInjectedThroughTheTableName(): void
    {
        $schema = $this->sqlite()->getSchemaBuilder();
        $table = "users') union select secret, 'x', 0, null, 0 from users --";

        $this->assertSame([], $schema->getColumns($table));
        $this->assertFalse($schema->hasColumn($table, 'TOPSECRET'));
        $this->assertSame([], $schema->getIndexes($table));
        $this->assertSame([], $schema->getForeignKeys($table));
    }

    public function testTableNamesAreEscapedInCatalogQueries(): void
    {
        $this->assertStringContainsString(
            "table_name = 'o''brien\\\\x'",
            $this->connection(MySqlConnection::class)->getSchemaGrammar()->compileColumns('db', "o'brien\\x")
        );
        $this->assertStringContainsString(
            "c.relname = 'o''brien'",
            $this->connection(PostgresConnection::class)->getSchemaGrammar()->compileColumns('db', 'public', "o'brien")
        );
        $this->assertStringContainsString(
            "obj.name = N'o''brien'",
            $this->connection(SqlServerConnection::class)->getSchemaGrammar()->compileColumns("o'brien")
        );
    }

    public function testMySqlDefaultValuesEscapeBackslashesAndQuotes(): void
    {
        $sql = $this->toSql($this->connection(MySqlConnection::class), 't', static function (Blueprint $table): void {
            $table->string('a')->default("\\', b int) engine=x; drop table users; -- ");
            $table->string('b')->default('C:\\');
            $table->boolean('c')->default(true);
        });

        $this->assertSame(
            'create table `t` (`a` varchar(255) not null default '
            . "'\\\\'', b int) engine=x; drop table users; -- ', "
            . "`b` varchar(255) not null default 'C:\\\\', `c` tinyint(1) not null default '1')",
            $sql[0]
        );
    }

    public function testMySqlCommentsEscapeBackslashesAndQuotes(): void
    {
        $connection = $this->connection(MySqlConnection::class);

        $this->assertSame(
            ["alter table `t` comment = 'dir C:\\\\ it''s'"],
            $this->toSql($connection, 't', static fn(Blueprint $table) => $table->comment("dir C:\\ it's"), false)
        );
        $this->assertSame(
            ["create table `t` (`a` varchar(255) not null comment 'it''s C:\\\\')"],
            $this->toSql($connection, 't', static fn(Blueprint $table) => $table->string('a')->comment("it's C:\\"))
        );
    }

    public function testMySqlCollationIsQuotedAndCharsetMustBeAName(): void
    {
        $connection = $this->connection(MySqlConnection::class);

        $this->assertSame(
            ["create table `t` (`a` varchar(255) character set utf8mb4 collate 'x'' , drop table y -- ' not null)"],
            $this->toSql(
                $connection,
                't',
                static fn(Blueprint $table) => $table->string('a')
                    ->charset('utf8mb4')
                    ->collation("x' , drop table y -- ")
            )
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->toSql($connection, 't', static fn(Blueprint $table) => $table->string('a')->charset('latin1, b int'));
    }

    public function testEnumValuesAndCheckColumnNamesAreEscaped(): void
    {
        $this->assertSame(
            ["create table `t` (`a` enum('it''s', 'b\\\\') not null, `s` set('it''s') not null)"],
            $this->toSql($this->connection(MySqlConnection::class), 't', static function (Blueprint $table): void {
                $table->enum('a', ["it's", 'b\\']);
                $table->set('s', ["it's"]);
            })
        );
        $this->assertSame(
            ['create table "t" ("a""b" varchar(255) check ("a""b" in (\'it\'\'s\')) not null)'],
            $this->toSql(
                $this->connection(PostgresConnection::class),
                't',
                static fn(Blueprint $table) => $table->enum('a"b', ["it's"])
            )
        );
        $this->assertStringContainsString(
            'check ("a""b" in (N\'it\'\'s\'))',
            $this->toSql(
                $this->connection(SqlServerConnection::class),
                't',
                static fn(Blueprint $table) => $table->enum('a"b', ["it's"])
            )[0]
        );

        $connection = $this->sqlite();
        $connection->useDefaultSchemaGrammar();
        $blueprint = new Blueprint('t');
        $blueprint->create();
        $blueprint->enum('a"b', ["it's", 'x']);
        $blueprint->build($connection, $connection->getSchemaGrammar());
        $connection->insert('insert into "t" ("a""b") values (?)', ["it's"]);

        $this->assertSame("it's", $connection->scalar('select "a""b" from "t"'));
    }

    public function testSqlServerCollationMustBeAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->toSql(
            $this->connection(SqlServerConnection::class),
            't',
            static fn(Blueprint $table) => $table->string('a')->collation('x not null, b int')
        );
    }
}
