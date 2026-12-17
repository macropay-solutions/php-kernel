<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\DetectsConcurrencyErrors;
use MacropaySolutions\Kernel\Database\DetectsLostConnections;
use MacropaySolutions\Kernel\Database\QueryException;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Values echoed back in an error message must not make it look like a lost connection or a deadlock.
 */
class DbCoreLostConnectionUserValuesTest extends TestCase
{
    use DetectsConcurrencyErrors;
    use DetectsLostConnections;

    public static function echoedValues(): array
    {
        return [
            'duplicate entry' => [
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x went away' for key 'u.name'",
                'x went away',
            ],
            'incorrect integer, truncated' => [
                "SQLSTATE[HY000]: General error: 1366 Incorrect integer value: 'Broken pipe and more' for column 'id'",
                'Broken pipe and more and even more text that got truncated',
            ],
            'quotes inside the value' => [
                "SQLSTATE[HY000]: General error: 1 bad JSON path: 'a' went away 'b'",
                "a' went away 'b",
            ],
            'postgres invalid input' => [
                'SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type integer: '
                    . '"deadlock detected"',
                'deadlock detected',
            ],
            'locked in sqlite message' => [
                "SQLSTATE[HY000]: General error: 1 no such function: 'database is locked'",
                'database is locked',
            ],
        ];
    }

    #[DataProvider('echoedValues')]
    public function testEchoedValuesAreNotDetected(string $message, string $binding): void
    {
        $e = $this->queryException($message, [$binding]);

        $this->assertFalse($this->causedByLostConnection($e));
        $this->assertFalse($this->causedByConcurrencyError($e));
    }

    public function testRealErrorsOfAStatementAreStillDetected(): void
    {
        $bindings = ['some value', 42];

        $this->assertTrue($this->causedByLostConnection(
            $this->queryException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away', $bindings)
        ));
        $this->assertTrue($this->causedByLostConnection($this->queryException(
            'SQLSTATE[08006] [7] connection to server at "db" (10.0.0.1), port 5432 failed: Connection refused',
            $bindings
        )));
        $this->assertTrue($this->causedByConcurrencyError($this->queryException(
            'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction',
            $bindings
        )));
        $this->assertTrue($this->causedByConcurrencyError(
            $this->queryException('SQLSTATE[HY000]: General error: 5 database is locked', $bindings)
        ));
    }

    public function testAnApostropheInsideAWordIsNotAQuote(): void
    {
        $this->assertTrue($this->causedByLostConnection($this->queryException(
            "SQLSTATE[HY000]: General error: 2013 Can't read: Lost connection to MySQL server at 'handshake'",
            []
        )));
    }

    public function testAnEchoedValueDoesNotReconnect(): void
    {
        $reconnects = 0;
        $connection = new SQLiteConnection(new \PDO('sqlite::memory:'), ':memory:', '', ['name' => 'c']);
        $connection->setReconnector(static function ($c) use (&$reconnects): void {
            $reconnects++;
            $c->setPdo(new \PDO('sqlite::memory:'));
        });

        try {
            $connection->select("select json_extract('{}', ?)", ['went away']);
            $this->fail('The query should fail.');
        } catch (QueryException) {
        }

        $this->assertSame(0, $reconnects);
    }

    private function queryException(string $message, array $bindings): QueryException
    {
        $previous = new \PDOException($message);

        if (1 === \preg_match('/SQLSTATE\[(\w{5})\]/', $message, $matches)) {
            $previous->errorInfo = [$matches[1], 0, $message];
        }

        return new QueryException('c', 'select ?', $bindings, $previous);
    }
}
