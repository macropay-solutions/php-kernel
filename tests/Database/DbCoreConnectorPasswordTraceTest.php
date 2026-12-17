<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\Connectors\MySqlConnector;
use PHPUnit\Framework\TestCase;

/**
 * The password of a failed connection attempt does not show up in the stack trace arguments.
 */
class DbCoreConnectorPasswordTraceTest extends TestCase
{
    public function testPasswordIsNotInTheTrace(): void
    {
        $previous = \ini_set('zend.exception_ignore_args', '0');

        try {
            (new MySqlConnector())->connect([
                'host' => '127.0.0.1',
                'port' => 1,
                'database' => 'db',
                'username' => 'user',
                'password' => 'secret-password-value',
            ]);
            $this->fail('The connection should fail.');
        } catch (\PDOException $e) {
            $leaked = false;

            foreach ($e->getTrace() as $frame) {
                foreach ($frame['args'] ?? [] as $argument) {
                    $leaked = $leaked || 'secret-password-value' === $argument
                        || (\is_array($argument) && \in_array('secret-password-value', $argument, true));
                }
            }

            $this->assertFalse($leaked);
        } finally {
            \ini_set('zend.exception_ignore_args', (string)$previous);
        }
    }
}
