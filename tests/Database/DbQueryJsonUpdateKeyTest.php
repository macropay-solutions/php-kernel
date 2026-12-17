<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\PostgresConnection;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\TestCase;

class DbQueryJsonUpdateKeyTest extends TestCase
{
    public function testSqliteDotInJsonPathDoesNotSwitchTheUpdatedColumn(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection = new SQLiteConnection($pdo, config: ['name' => 'sqlite']);
        $pdo->exec('create table users (id integer primary key, settings text, is_admin integer)');
        $pdo->exec("insert into users (id, settings, is_admin) values (1, '{}', 0)");

        $connection->table('users')->where('id', 1)->update(['settings->theme.is_admin' => 1]);

        $row = $pdo->query('select settings, is_admin from users')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(0, $row['is_admin']);
        $this->assertSame(['theme.is_admin' => 1], \json_decode($row['settings'], true));
    }

    public function testSqliteQualifiedJsonKeyStillUpdatesTheJsonColumn(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $query = $connection->table('users')->where('id', 1);

        $values = ['users.settings->a->b' => 1, 'users.name' => 'x'];

        $sql = $connection->getQueryGrammar()->compileUpdate($query, $values);

        $this->assertSame(
            'update "users" set "name" = ?, "settings" = json_patch(ifnull("settings", json(\'{}\')), json(?))'
            . ' where "id" = ?',
            $sql
        );
    }

    public function testPostgresDotInJsonPathDoesNotSwitchTheUpdatedColumn(): void
    {
        $connection = new PostgresConnection(new PDO('sqlite::memory:'), config: ['name' => 'pgsql']);
        $query = $connection->table('users')->where('id', 1);

        $sql = $connection->getQueryGrammar()->compileUpdate($query, ['settings->x.perms->role' => 'admin']);

        $this->assertSame(
            'update "users" set "settings" = jsonb_set("settings"::jsonb, \'{"x.perms","role"}\', ?) where "id" = ?',
            $sql
        );
    }

    public function testPostgresQualifiedKeysStillDropTheTable(): void
    {
        $connection = new PostgresConnection(new PDO('sqlite::memory:'), config: ['name' => 'pgsql']);
        $query = $connection->table('users')->where('id', 1);

        $sql = $connection->getQueryGrammar()->compileUpdate($query, ['users.settings->a' => 1, 'users.name' => 'x']);

        $this->assertSame(
            'update "users" set "settings" = jsonb_set("settings"::jsonb, \'{"a"}\', ?), "name" = ? where "id" = ?',
            $sql
        );
    }
}
