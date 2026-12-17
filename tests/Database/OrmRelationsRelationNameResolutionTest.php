<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\Relations\HasMany;
use MacropaySolutions\Kernel\Database\Obvious\Relations\HasOne;
use MacropaySolutions\Kernel\Database\Obvious\SoftDeletes;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher;
use PDO;
use PHPUnit\Framework\TestCase;

class OrmRelationsRelationNameResolutionTest extends TestCase
{
    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $this->connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());
        $this->connection->statement(
            'create table users (id integer primary key, name text, deleted_at text, created_at text, updated_at text)'
        );
        $this->connection->statement('create table posts (id integer primary key, user_id int, title text)');
        $this->connection->table('users')->insert(['id' => 1, 'name' => 'a', 'deleted_at' => '2020-01-01 00:00:00']);
        $this->connection->table('posts')->insert(['id' => 1, 'user_id' => 1, 'title' => 't']);
        OrmRelationsRelationNameResolutionTestUser::$calls = [];
    }

    protected function tearDown(): void
    {
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    private function trashedUser(): OrmRelationsRelationNameResolutionTestUser
    {
        return OrmRelationsRelationNameResolutionTestUser::query()->withTrashed()->find(1);
    }

    private function assertStillTrashed(): void
    {
        $this->assertSame('2020-01-01 00:00:00', $this->connection->table('users')->value('deleted_at'));
        $this->assertSame([], OrmRelationsRelationNameResolutionTestUser::$calls);
    }

    public function testWithRestoreDoesNotRestore(): void
    {
        try {
            OrmRelationsRelationNameResolutionTestUser::query()->withTrashed()->with('restore')->get();
        } catch (\Throwable) {
        }

        $this->assertStillTrashed();
    }

    public function testWhereHasRestoreDoesNotRestore(): void
    {
        try {
            $this->trashedUser()->newQuery()->withTrashed()->whereHas('restore')->get();
        } catch (\Throwable) {
        }

        $this->assertStillTrashed();
    }

    public function testGetAttributeRestoreDoesNotRestore(): void
    {
        $user = $this->trashedUser();

        try {
            $this->assertNull($user->getAttribute('restore'));
        } catch (\Throwable) {
        }

        $this->assertStillTrashed();
    }

    public function testIssetOffsetRestoreDoesNotRestore(): void
    {
        $user = $this->trashedUser();

        try {
            $this->assertFalse(isset($user['restore']));
        } catch (\Throwable) {
        }

        $this->assertStillTrashed();
    }

    public function testPublicNonRelationMethodIsNotCalled(): void
    {
        try {
            OrmRelationsRelationNameResolutionTestUser::query()->withTrashed()->with('notify')->get();
        } catch (\Throwable) {
        }

        $this->assertStillTrashed();
    }

    public function testTypedMethodRelationStillResolves(): void
    {
        $users = OrmRelationsRelationNameResolutionTestUser::query()->withTrashed()->with('posts')->get();
        $this->assertCount(1, $users->first()->getRelation('posts'));

        $count = OrmRelationsRelationNameResolutionTestUser::query()->withTrashed()->whereHas('posts')->count();
        $this->assertSame(1, $count);

        $this->assertSame('t', $this->trashedUser()->firstPost->title);
        $this->assertSame('t', $this->trashedUser()->postEither->title);
    }

    public function testUntypedMethodRelationNoLongerResolves(): void
    {
        $user = $this->trashedUser();

        $this->assertFalse($user->isRelation('untypedPosts'));
        $this->assertNull($user->untypedPosts);
    }
}

class OrmRelationsRelationNameResolutionTestUser extends Model
{
    use SoftDeletes {
        restore as softDeletesRestore;
    }

    public static array $calls = [];

    protected string $table = 'users';

    public function posts(): HasMany
    {
        return $this->hasMany(OrmRelationsRelationNameResolutionTestPost::class, 'user_id', 'id');
    }

    public function firstPost(): ?HasOne
    {
        return $this->hasOne(OrmRelationsRelationNameResolutionTestPost::class, 'user_id', 'id');
    }

    public function postEither(): HasOne|HasMany
    {
        return $this->hasOne(OrmRelationsRelationNameResolutionTestPost::class, 'user_id', 'id');
    }

    public function untypedPosts()
    {
        return $this->hasMany(OrmRelationsRelationNameResolutionTestPost::class, 'user_id', 'id');
    }

    public function restore()
    {
        self::$calls[] = 'restore';

        return $this->softDeletesRestore();
    }

    public function notify(): string
    {
        self::$calls[] = 'notify';

        return 'sent';
    }
}

class OrmRelationsRelationNameResolutionTestPost extends Model
{
    protected string $table = 'posts';
}
