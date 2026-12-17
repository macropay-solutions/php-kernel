<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Contracts\Database\ModelIdentifier;
use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\Relations\Pivot;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher;
use MacropaySolutions\Kernel\Queue\SerializesAndRestoresModelIdentifiers;
use PDO;
use PHPUnit\Framework\TestCase;

class OrmRelationsPivotRestorationTest extends TestCase
{
    protected function setUp(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());
        $connection->statement('create table role_user (user_id int, role_id int, note text)');
        $connection->table('role_user')->insert([
            ['user_id' => 1, 'role_id' => 2, 'note' => 'yes'],
            ['user_id' => 1, 'role_id' => 3, 'note' => 'no'],
        ]);
    }

    protected function tearDown(): void
    {
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public function testPivotWithoutIdIsRestoredFromItsQueueableId(): void
    {
        $restorer = new OrmRelationsPivotRestorationTestRestorer();
        $pivot = $restorer->restoreModel(
            new ModelIdentifier(OrmRelationsPivotRestorationTestPivot::class, 'user_id:1:role_id:2', [], 'sqlite')
        );

        $this->assertInstanceOf(OrmRelationsPivotRestorationTestPivot::class, $pivot);
        $this->assertSame('yes', $pivot->getAttributeValue('note'));
    }
}

class OrmRelationsPivotRestorationTestPivot extends Pivot
{
    protected string $table = 'role_user';
}

class OrmRelationsPivotRestorationTestRestorer
{
    use SerializesAndRestoresModelIdentifiers;
}
