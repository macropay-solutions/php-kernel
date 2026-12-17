<?php

namespace MacropaySolutions\Kernel\Tests\Database\Schema;

use MacropaySolutions\Kernel\Database\Connection;
use MacropaySolutions\Kernel\Database\PostgresConnection;
use MacropaySolutions\Kernel\Database\Schema\Blueprint;
use MacropaySolutions\Kernel\Database\SqlServerConnection;
use PHPUnit\Framework\TestCase;

class DbSchemaIdentifierQuotingTest extends TestCase
{
    private function connection(string $class, string $prefix = ''): Connection
    {
        $connection = new $class(static fn() => null, 'db', $prefix, ['database' => 'db']);
        $connection->useDefaultSchemaGrammar();

        return $connection;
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

    public function testPostgresEscapeNamesEscapesEmbeddedDoubleQuotes(): void
    {
        $grammar = $this->connection(PostgresConnection::class)->getSchemaGrammar();

        $this->assertSame(
            ['"public"."x""; drop table users; --"', '"public"."users"', '"users"'],
            $grammar->escapeNames(['public.x"; drop table users; --', '"public"."users"', 'users'])
        );
        $this->assertSame(
            'drop table "public"."a"" , ""keep" cascade',
            $grammar->compileDropAllTables(['public.a" , "keep'])
        );
    }

    public function testSqlServerTemporaryTablePrefixDoesNotLeakIntoLaterBlueprints(): void
    {
        $connection = $this->connection(SqlServerConnection::class, 'p_');

        $this->assertStringStartsWith(
            'create table "#tmp"',
            $this->toSql($connection, 'tmp', static function (Blueprint $table): void {
                $table->temporary();
                $table->id();
            })[0]
        );
        $this->assertStringStartsWith(
            'create table "p_users"',
            $this->toSql($connection, 'users', static fn(Blueprint $table) => $table->id())[0]
        );
        $this->assertSame('p_', $connection->getSchemaGrammar()->getTablePrefix());
    }

    public function testSqlServerDropDefaultConstraintEscapesNames(): void
    {
        $sql = $this->toSql(
            $this->connection(SqlServerConnection::class),
            "o'b]x",
            static fn(Blueprint $table) => $table->dropColumn("a') or 1=1; drop table users;--"),
            false
        )[0];

        $this->assertStringContainsString("'ALTER TABLE [dbo].[o''b]]x] DROP CONSTRAINT '", $sql);
        $this->assertStringContainsString("OBJECT_ID('[dbo].[o''b]]x]')", $sql);
        $this->assertStringContainsString("[name] in ('a'') or 1=1; drop table users;--')", $sql);
    }

    public function testSqlServerRenameIndexEscapesQuotesInTheName(): void
    {
        $sql = $this->toSql(
            $this->connection(SqlServerConnection::class),
            'users',
            static fn(Blueprint $table) => $table->renameIndex("a'); drop table users; --", 'b'),
            false
        );

        $this->assertSame(
            'sp_rename N\'"users"."a\'\'); drop table users; --"\', "b", N\'INDEX\'',
            $sql[0]
        );
    }
}
