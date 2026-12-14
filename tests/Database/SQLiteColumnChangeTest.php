<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\QueryException;
use MacropaySolutions\Kernel\Database\Schema\Blueprint;
use MacropaySolutions\Kernel\Database\Schema\Builder;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Doctrine DBAL changes, drops and renames SQLite columns by dropping and recreating the table, one statement after
 * another: a failure lost the rows and the dropped table deleted the rows of its children. The rebuild is now all or
 * nothing and runs with the foreign keys off.
 */
class SQLiteColumnChangeTest extends TestCase
{
    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        if (!\class_exists('Doctrine\DBAL\Connection')) {
            $this->markTestSkipped('Column changes on SQLite need doctrine/dbal.');
        }

        $this->connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $this->connection->statement('pragma foreign_keys = on');
        $schema = $this->connection->getSchemaBuilder();
        $schema->create('items', static function (Blueprint $table): void {
            $table->id();
            $table->integer('price')->nullable();
        });
        $schema->create('children', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
        });
        $this->connection->insert('insert into items (id, price) values (1, 100), (2, null)');
        $this->connection->insert('insert into children (item_id) values (1), (2)');
    }

    public function testAFailedChangeKeepsTheRowsAndTheChildren(): void
    {
        try {
            $this->changePriceToNotNullable();
            $this->fail('The change should fail on the null price.');
        } catch (QueryException) {
        }

        $this->assertRows([[1, 100], [2, null]], [[1, 1], [2, 2]]);
        $this->assertSame(1, (int)$this->connection->scalar('pragma foreign_keys'));
        // the temporary copy of the rows was rolled back too
        $this->assertSame(0, (int)$this->connection->scalar('select count(*) from sqlite_temp_master'));
    }

    public function testAChangeKeepsTheChildren(): void
    {
        $this->connection->update('update items set price = 50 where price is null');

        $this->changePriceToNotNullable();

        $this->assertRows([[1, 100], [2, 50]], [[1, 1], [2, 2]]);
        $this->assertSame(1, (int)$this->connection->scalar('pragma foreign_keys'));
        $this->assertSame(1, $this->priceNotNull());
    }

    public function testAChangeInsideATransactionWithForeignKeysIsRefused(): void
    {
        $this->connection->update('update items set price = 50 where price is null');

        try {
            $this->connection->transaction(fn () => $this->changePriceToNotNullable());
            $this->fail('The change should be refused inside a transaction.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot run inside a transaction', $e->getMessage());
        }

        $this->assertCounts(2, 2);
        $this->assertSame(0, $this->priceNotNull());
    }

    public function testAChangeWithForeignKeysOffLeavesThemOff(): void
    {
        $this->connection->statement('pragma foreign_keys = off');
        $this->connection->update('update items set price = 50 where price is null');

        $this->changePriceToNotNullable();

        $this->assertCounts(2, 2);
        $this->assertSame(0, (int)$this->connection->scalar('pragma foreign_keys'));
    }

    public function testAChangeWithNativeOperationsStillRunsAllOrNothing(): void
    {
        $native = Builder::$alwaysUsesNativeSchemaOperationsIfPossible;
        Builder::useNativeSchemaOperationsIfPossible();

        try {
            $this->changePriceToNotNullable();
            $this->fail('The change should fail on the null price.');
        } catch (QueryException) {
        } finally {
            Builder::useNativeSchemaOperationsIfPossible($native);
        }

        $this->assertCounts(2, 2);
    }

    public function testDroppingAndRenamingColumnsKeepTheChildren(): void
    {
        $schema = $this->connection->getSchemaBuilder();
        $schema->table('items', static function (Blueprint $table): void {
            $table->dropColumn('price');
        });
        $schema->table('items', static function (Blueprint $table): void {
            $table->integer('cost')->nullable();
        });
        $schema->table('items', static function (Blueprint $table): void {
            $table->renameColumn('cost', 'amount');
        });

        $this->assertCounts(2, 2);
        $this->assertSame(1, (int)$this->connection->scalar('pragma foreign_keys'));
    }

    public function testOlderBrokenReferencesDoNotBlockTheRebuild(): void
    {
        // a child row pointing nowhere, inserted while the foreign keys were off
        $this->connection->statement('pragma foreign_keys = off');
        $this->connection->insert('insert into children (item_id) values (3)');
        $this->connection->statement('pragma foreign_keys = on');
        $this->connection->update('update items set price = 50 where price is null');

        $this->changePriceToNotNullable();

        $this->assertCounts(2, 3);
        $this->assertSame(1, $this->priceNotNull());
    }

    public function testARebuildBreakingTheReferencesIsRolledBack(): void
    {
        $this->connection->statement(
            'create table codes (id integer primary key, code varchar(10) collate nocase not null unique)'
        );
        $this->connection->statement(
            'create table code_children (id integer primary key, code varchar(10) not null references codes(code))'
        );
        $this->connection->insert("insert into codes (code) values ('abc')");
        $this->connection->insert("insert into code_children (code) values ('ABC')");

        try {
            // the recreated table loses the unique constraint the children reference
            $this->connection->getSchemaBuilder()->table('codes', static function (Blueprint $table): void {
                $table->string('code', 10)->collation('binary')->change();
            });
            $this->fail('The rebuild should be rolled back by the foreign key check.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('foreign key mismatch', $e->getMessage());
        }

        $this->assertStringContainsString(
            'unique',
            (string)$this->connection->scalar("select sql from sqlite_master where name = 'codes'")
        );
        $this->assertSame(1, (int)$this->connection->scalar('pragma foreign_keys'));
    }

    public function testARebuildAddingABrokenReferenceIsRolledBack(): void
    {
        $this->connection->statement('create table codes (id integer primary key, code varchar(10) collate nocase)');
        // a separate index survives the rebuild, so the reference matches no row instead of no key
        $this->connection->statement('create unique index codes_code_unique on codes (code)');
        $this->connection->statement(
            'create table code_children (id integer primary key, code varchar(10) not null references codes(code))'
        );
        $this->connection->insert("insert into codes (code) values ('abc')");
        $this->connection->insert("insert into code_children (code) values ('ABC')");

        try {
            $this->connection->getSchemaBuilder()->table('codes', static function (Blueprint $table): void {
                $table->string('code', 10)->nullable()->collation('binary')->change();
            });
            $this->fail('The rebuild should be rolled back by the foreign key check.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('breaks foreign key constraints', $e->getMessage());
        }

        $this->assertStringContainsString(
            'nocase',
            (string)$this->connection->scalar("select sql from sqlite_master where name = 'codes'")
        );
        $this->assertSame([], $this->connection->select('pragma foreign_key_check'));
        $this->assertSame(1, (int)$this->connection->scalar('pragma foreign_keys'));
    }

    public function testBinaryValuesBreakingTheSameForeignKeyAreToldApart(): void
    {
        $this->connection->statement(
            'create table blobs (id integer primary key, item_id blob references items(id))'
        );
        $this->connection->statement('pragma foreign_keys = off');
        $this->connection->insert("insert into blobs (item_id) values (x'ff00'), (x'fe00')");
        $count = new \ReflectionMethod($this->connection->getSchemaBuilder(), 'countForeignKeyViolations');

        $this->assertCount(2, $count->invoke($this->connection->getSchemaBuilder()));
    }

    public function testViolationsOfTwoForeignKeysToTheSameParentAreToldApart(): void
    {
        $this->connection->statement(
            'create table pairs (id integer primary key, a integer references items(id), '
            . 'b integer references items(id))'
        );
        $this->connection->statement('pragma foreign_keys = off');
        $this->connection->insert('insert into pairs (a, b) values (9, 1)');
        $count = new \ReflectionMethod($this->connection->getSchemaBuilder(), 'countForeignKeyViolations');
        $before = $count->invoke($this->connection->getSchemaBuilder());

        // the broken reference moves from a to b: same child, same parent, same number of violations
        $this->connection->update('update pairs set a = 1, b = 9');
        $after = $count->invoke($this->connection->getSchemaBuilder());

        $this->assertSame(['pairs (a) items (id) [9]' => 1], $before);
        $this->assertSame(['pairs (b) items (id) [9]' => 1], $after);
    }

    public function testAnotherRowBreakingTheSameForeignKeyIsToldApart(): void
    {
        $this->connection->statement('pragma foreign_keys = off');
        $this->connection->insert('insert into children (item_id) values (8)');
        $count = new \ReflectionMethod($this->connection->getSchemaBuilder(), 'countForeignKeyViolations');
        $before = $count->invoke($this->connection->getSchemaBuilder());

        // the broken row is fixed and another one breaks the same foreign key: the count stays 1
        $this->connection->update('update children set item_id = 1 where item_id = 8');
        $this->connection->update('update children set item_id = 7 where id = 1');
        $after = $count->invoke($this->connection->getSchemaBuilder());

        $this->assertSame(['children (item_id) items (id) [8]' => 1], $before);
        $this->assertSame(['children (item_id) items (id) [7]' => 1], $after);
    }

    private function changePriceToNotNullable(): void
    {
        $this->connection->getSchemaBuilder()->table('items', static function (Blueprint $table): void {
            $table->integer('price')->nullable(false)->change();
        });
    }

    private function priceNotNull(): int
    {
        return (int)$this->connection->scalar(
            "select \"notnull\" from pragma_table_info('items') where name = 'price'"
        );
    }

    private function assertRows(array $items, array $children): void
    {
        $this->assertSame($items, \array_map(
            static fn(object $row): array => [(int)$row->id, null === $row->price ? null : (int)$row->price],
            $this->connection->select('select id, price from items order by id')
        ));
        $this->assertSame($children, \array_map(
            static fn(object $row): array => [(int)$row->id, (int)$row->item_id],
            $this->connection->select('select id, item_id from children order by id')
        ));
    }

    private function assertCounts(int $items, int $children): void
    {
        $this->assertSame($items, (int)$this->connection->scalar('select count(*) from items'));
        $this->assertSame($children, (int)$this->connection->scalar('select count(*) from children'));
    }
}
