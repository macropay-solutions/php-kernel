<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Config\Repository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Database\Connectors\ConnectionFactory;
use MacropaySolutions\Kernel\Database\DatabaseManager;
use PHPUnit\Framework\TestCase;

/**
 * A connection opened with connectUsing() reconnects with its own configuration, not the static one of that name.
 */
class DbCoreConnectUsingReconnectTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @\unlink($file);
        }
    }

    public function testReconnectKeepsTheRuntimeConfiguration(): void
    {
        $static = $this->file();
        $runtime = $this->file();
        $db = $this->manager($static);

        $connection = $db->connectUsing('main', ['driver' => 'sqlite', 'database' => $runtime], true);

        $this->assertSame($runtime, $this->fileOf($connection));

        $connection->reconnect();

        $this->assertSame($runtime, $this->fileOf($connection));
        $this->assertSame($runtime, $this->fileOf($db->reconnect('main')));
    }

    public function testPurgeForgetsTheRuntimeConfiguration(): void
    {
        $static = $this->file();
        $db = $this->manager($static);

        $db->connectUsing('main', ['driver' => 'sqlite', 'database' => $this->file()], true);
        $db->purge('main');

        $this->assertSame($static, $this->fileOf($db->connection('main')));
    }

    private function manager(string $static): DatabaseManager
    {
        $app = new Container();
        $app->instance('config', new Repository([
            'database' => [
                'default' => 'main',
                'connections' => ['main' => ['driver' => 'sqlite', 'database' => $static]],
            ],
        ]));

        return new DatabaseManager($app, new ConnectionFactory($app));
    }

    private function fileOf($connection): string
    {
        return $connection->selectOne('PRAGMA database_list')->file;
    }

    private function file(): string
    {
        $file = \tempnam(\sys_get_temp_dir(), 'dbcore');
        $this->files[] = $file;

        return \realpath($file);
    }
}
