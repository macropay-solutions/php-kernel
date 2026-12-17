<?php

namespace MacropaySolutions\Kernel\Tests\Database\Schema;

use MacropaySolutions\Kernel\Database\MySqlConnection;
use MacropaySolutions\Kernel\Database\PostgresConnection;
use MacropaySolutions\Kernel\Database\Schema\MySqlSchemaState;
use MacropaySolutions\Kernel\Database\Schema\PostgresSchemaState;
use MacropaySolutions\Kernel\Database\Schema\SqliteSchemaState;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class DbSchemaStateShellTest extends TestCase
{
    private string $dir;

    private string $cwd;

    protected function setUp(): void
    {
        $this->dir = \sys_get_temp_dir() . '/db-schema-state-' . \bin2hex(\random_bytes(6));
        \mkdir($this->dir);
        $this->cwd = \getcwd();
        \chdir($this->dir);
    }

    protected function tearDown(): void
    {
        \chdir($this->cwd);

        foreach (\scandir($this->dir) as $file) {
            if ('.' !== $file && '..' !== $file) {
                \unlink($this->dir . '/' . $file);
            }
        }

        \rmdir($this->dir);
    }

    private function factory(string $binary): \Closure
    {
        return static fn(...$arguments) => Process::fromShellCommandline(
            \str_replace($binary . ' ', 'true ', $arguments[0])
        )->setTimeout(null);
    }

    public function testPostgresDumpQuotesThePathAndTheMigrationTable(): void
    {
        $connection = new PostgresConnection(static fn() => null, 'db', '', [
            'database' => 'db', 'username' => 'u', 'password' => 'p', 'host' => 'h', 'port' => 5432,
        ]);
        $state = new class ($connection, new Filesystem(), $this->factory('pg_dump')) extends PostgresSchemaState {
            public function hasMigrationTable(): bool
            {
                return true;
            }
        };
        $state->withMigrationTable('m; touch table #');

        $state->dump($connection, 'out; touch path #');

        $this->assertFileDoesNotExist($this->dir . '/path');
        $this->assertFileDoesNotExist($this->dir . '/table');
        $this->assertFileExists($this->dir . '/out; touch path #');
    }

    public function testMySqlMigrationTableIsQuoted(): void
    {
        $connection = new MySqlConnection(static fn() => null, 'db', '', [
            'database' => 'db', 'username' => 'u', 'password' => 'p',
        ]);
        $state = new class ($connection, new Filesystem(), $this->factory('mysqldump')) extends MySqlSchemaState {
            protected function baseDumpCommand()
            {
                return 'mysqldump "${:FRAMEWORK_LOAD_DATABASE}"';
            }
        };
        $state->withMigrationTable('m; touch table #');
        \touch($this->dir . '/schema.sql');

        (new \ReflectionMethod($state, 'appendMigrationData'))->invoke($state, $this->dir . '/schema.sql');

        $this->assertFileDoesNotExist($this->dir . '/table');
    }

    public function testMySqlDumpRetriesAreCapped(): void
    {
        $counter = $this->dir . '/counter';
        $command = 'n=$(cat "' . $counter . '" 2>/dev/null || echo 0); n=$((n+1)); echo $n > "' . $counter . '"; '
            . 'if [ $n -gt 40 ]; then echo other >&2; else echo column-stat""istics >&2; fi; exit 1';
        $connection = new MySqlConnection(static fn() => null, 'db', '', ['database' => 'db', 'username' => 'u']);
        $state = new MySqlSchemaState($connection, new Filesystem());

        try {
            (new \ReflectionMethod($state, 'executeDumpProcess'))
                ->invoke($state, Process::fromShellCommandline($command), null, []);
            $this->fail('The dump process should fail.');
        } catch (\Exception $e) {
            $this->assertSame('Dump execution exceeded maximum depth of 30.', $e->getMessage());
        }

        $this->assertSame('31', \trim(\file_get_contents($counter)));
    }

    public function testSqliteDumpQuotesTheMigrationTable(): void
    {
        $connection = new SQLiteConnection(new \PDO('sqlite::memory:'), ':memory:', '', ['database' => ':memory:']);
        $state = new SqliteSchemaState($connection, new Filesystem(), $this->factory('sqlite3'));
        $state->withMigrationTable('m\'"; touch table; "\'');
        \touch($this->dir . '/schema.sql');

        (new \ReflectionMethod($state, 'appendMigrationData'))->invoke($state, $this->dir . '/schema.sql');

        $this->assertFileDoesNotExist($this->dir . '/table');
    }
}
