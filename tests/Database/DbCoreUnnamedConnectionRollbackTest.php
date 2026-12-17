<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\DatabaseTransactionsManager;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use PHPUnit\Framework\TestCase;

/**
 * A rollback on a connection without a name rethrows the exception of the transaction.
 */
class DbCoreUnnamedConnectionRollbackTest extends TestCase
{
    public function testOriginalExceptionIsRethrown(): void
    {
        $connection = new SQLiteConnection(new \PDO('sqlite::memory:'), ':memory:', '', ['driver' => 'sqlite']);
        $connection->setTransactionManager(new DatabaseTransactionsManager());

        try {
            $connection->transaction(static function (): void {
                throw new \RuntimeException('app error');
            });
            $this->fail('The transaction should throw.');
        } catch (\RuntimeException $e) {
            $this->assertSame('app error', $e->getMessage());
        }

        $this->assertSame(0, $connection->transactionLevel());
    }
}
