<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\Connection;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;

class ConnectionGetPdoForSelectOverrideTest extends ApplicationTestCase
{
    private function pdoWith(string $value): \PDO
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE t (v TEXT)');
        $pdo->exec("INSERT INTO t (v) VALUES ('" . $value . "')");

        return $pdo;
    }

    private function freshConnection(string $name): Connection
    {
        $this->app->make('config')->set('database.connections.' . $name, [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        return $this->app->make('db')->connection($name);
    }

    public function testContainerResolvesTheBoundSubclassAndHonorsItsGetPdoForSelectOverride(): void
    {
        // di() routes through the container (honoring bindings) only once the app is booted,
        // which in production is always true by the time a connection is resolved for a request.
        $this->app->bind(SQLiteConnection::class, ReadForcingSQLiteConnection::class, false);
        $this->app->boot();

        $connection = $this->freshConnection('ro_test');

        $this->assertInstanceOf(ReadForcingSQLiteConnection::class, $connection);

        $connection->setPdo($this->pdoWith('WRITE'))->setReadPdo($this->pdoWith('READ'));

        // useReadPdo=false is what useWritePdo() produces; the override must ignore it.
        $this->assertSame('READ', $connection->scalar('select v from t', [], false));
    }

    public function testWithoutTheOverrideAWriteRequestedSelectUsesTheWritePdo(): void
    {
        $connection = $this->freshConnection('rw_test');

        $this->assertInstanceOf(SQLiteConnection::class, $connection);

        $connection->setPdo($this->pdoWith('WRITE'))->setReadPdo($this->pdoWith('READ'));

        $this->assertSame('WRITE', $connection->scalar('select v from t', [], false));
    }
}

class ReadForcingSQLiteConnection extends SQLiteConnection
{
    protected function getPdoForSelect($useReadPdo = true)
    {
        return $this->getReadPdo();
    }
}
