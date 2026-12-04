<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\PostgresConnection;
use PHPUnit\Framework\TestCase;

/**
 * A quote in a json path key ended the SQL string literal.
 */
class PostgresJsonPathQuotingTest extends TestCase
{
    public function testQuotesInJsonPathKeysAreEscaped(): void
    {
        $connection = new PostgresConnection(new \PDO('sqlite::memory:'), 'app', '', ['driver' => 'pgsql']);

        $this->assertSame(
            'select * from "users" where "meta"->>\'a\'\' or 1=1 --\' = ?',
            $connection->table('users')->where("meta->a' or 1=1 --", 1)->toSql()
        );
        $this->assertSame(
            'select * from "users" where "meta"->\'a\'\'b\'->>\'c\' = ?',
            $connection->table('users')->where("meta->a'b->c", 1)->toSql()
        );
        $this->assertSame(
            'update "users" set "meta" = jsonb_set("meta"::jsonb, \'{"a\'\'b","c\\"d"}\', ?)',
            $connection->getQueryGrammar()->compileUpdate(
                $connection->table('users'),
                ["meta->a'b->c\"d" => 1]
            )
        );
        $this->assertSame(
            'update "users" set "meta" = jsonb_set("meta"::jsonb, \'{"a\\\\","b"}\', ?)',
            $connection->getQueryGrammar()->compileUpdate($connection->table('users'), ['meta->a\\->b' => 1])
        );
    }
}
