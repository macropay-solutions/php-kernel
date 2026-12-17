<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\Connectors\MySqlConnector;
use MacropaySolutions\Kernel\Database\Connectors\PostgresConnector;
use MacropaySolutions\Kernel\Database\Connectors\SqlServerConnector;
use PHPUnit\Framework\TestCase;

/**
 * Config values cannot add parameters to a DSN.
 */
class DbCoreDsnConfigValuesTest extends TestCase
{
    public function testSemicolonIsRejectedInMySqlDsn(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->dsn(new MySqlConnector(), ['host' => 'db', 'database' => 'app;unix_socket=/tmp/evil.sock']);
    }

    public function testSemicolonIsRejectedInSqlServerDsn(): void
    {
        $connector = new class () extends SqlServerConnector {
            protected function getAvailableDrivers()
            {
                return ['sqlsrv'];
            }
        };

        $this->expectException(\InvalidArgumentException::class);

        $this->dsn($connector, ['host' => 'db', 'database' => 'app;Encrypt=no']);
    }

    public function testPostgresValuesAreEscaped(): void
    {
        $dsn = $this->dsn(new PostgresConnector(), [
            'host' => 'db',
            'database' => "app' sslmode='disable",
            'application_name' => "x\\' sslmode=disable",
            'sslmode' => 'require',
        ]);

        $this->assertSame(
            "pgsql:host=db;dbname='app\\' sslmode=\\'disable';application_name='x\\\\\\' sslmode=disable';"
                . 'sslmode=require',
            $dsn
        );
    }

    public function testPlainValuesAreUnchanged(): void
    {
        $this->assertSame(
            "pgsql:host=db;dbname='app';port=5432;client_encoding='utf8';sslmode=require",
            $this->dsn(new PostgresConnector(), [
                'host' => 'db',
                'port' => 5432,
                'database' => 'app',
                'charset' => 'utf8',
                'sslmode' => 'require',
            ])
        );
        $this->assertSame(
            'mysql:host=db;port=3306;dbname=app',
            $this->dsn(new MySqlConnector(), ['host' => 'db', 'port' => 3306, 'database' => 'app'])
        );
    }

    private function dsn(object $connector, array $config): string
    {
        return (new \ReflectionMethod($connector, 'getDsn'))->invoke($connector, $config);
    }
}
