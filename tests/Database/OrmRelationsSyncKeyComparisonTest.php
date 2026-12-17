<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\Relations\BelongsToMany;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher;
use PDO;
use PHPUnit\Framework\TestCase;

class OrmRelationsSyncKeyComparisonTest extends TestCase
{
    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $this->connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());
        $this->connection->statement('create table users (id integer primary key)');
        $this->connection->statement('create table roles (id integer primary key, code text)');
        $this->connection->statement('create table role_user (user_id int, role_id int)');
        $this->connection->statement('create table code_user (user_id int, role_code text)');
        $this->connection->table('users')->insert(['id' => 1]);
        $this->connection->table('roles')->insert([['id' => 1, 'code' => '1'], ['id' => 2, 'code' => '01']]);
        $this->connection->table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $this->connection->table('code_user')->insert(['user_id' => 1, 'role_code' => '1']);
    }

    protected function tearDown(): void
    {
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public function testEquivalentIntegerKeyKeepsTheExistingPivot(): void
    {
        $user = OrmRelationsSyncKeyComparisonTestUser::query()->find(1);

        $changes = $user->roles()->sync(['01']);

        $this->assertSame(['attached' => [], 'detached' => [], 'updated' => []], $changes);
        $this->assertSame([1], $this->connection->table('role_user')->pluck('role_id')->all());
        $this->assertSame(['attached' => [], 'detached' => [], 'updated' => []], $user->roles()->sync([1]));
        $this->assertSame(['attached' => [], 'detached' => [], 'updated' => []], $user->roles()->sync(['1']));
    }

    public function testNonPrimaryStringRelatedKeysCompareAsStrings(): void
    {
        $user = OrmRelationsSyncKeyComparisonTestUser::query()->find(1);

        $changes = $user->rolesByCode()->sync(['01']);

        $this->assertSame([1], $changes['detached']);
        $this->assertSame([1], $changes['attached']);
        $this->assertSame(['01'], $this->connection->table('code_user')->pluck('role_code')->all());
    }
}

class OrmRelationsSyncKeyComparisonTestRole extends Model
{
    protected string $table = 'roles';
}

class OrmRelationsSyncKeyComparisonTestUser extends Model
{
    protected string $table = 'users';

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            OrmRelationsSyncKeyComparisonTestRole::class,
            'role_user',
            'user_id',
            'role_id',
            'id',
            'id',
            'roles'
        );
    }

    public function rolesByCode(): BelongsToMany
    {
        return $this->belongsToMany(
            OrmRelationsSyncKeyComparisonTestRole::class,
            'code_user',
            'user_id',
            'role_code',
            'id',
            'code',
            'rolesByCode'
        );
    }
}
