<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use InvalidArgumentException;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * The operator of whereRowValues() was compiled into the SQL as given.
 */
class RowValuesOperatorTest extends TestCase
{
    public function testAnInvalidOperatorIsRejected(): void
    {
        $query = (new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']))->table('users');

        $this->expectException(InvalidArgumentException::class);

        $query->whereRowValues(['a', 'b'], '= (1, 1)) or 1=1 --', [1, 2]);
    }

    public function testAValidOperatorIsCompiled(): void
    {
        $query = (new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']))->table('users');

        $this->assertSame(
            'select * from "users" where ("a", "b") < (?, ?) or ("a", "b") = (?, ?)',
            $query->whereRowValues(['a', 'b'], '<', [1, 2])->orWhereRowValues(['a', 'b'], '=', [3, 4])->toSql()
        );
    }
}
