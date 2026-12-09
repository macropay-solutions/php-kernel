<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\Relations\BelongsToMany;
use MacropaySolutions\Kernel\Database\Obvious\Relations\HasMany;
use MacropaySolutions\Kernel\Database\Obvious\Relations\HasManyThrough;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * In the short form of whereRelation(), wherePivot(), whereNot() and their variants the value landed in the
 * operator slot: "<>" or "!=" from a request turned the condition into IS NOT NULL and matched every row.
 */
class ShortFormWhereHelpersTest extends TestCase
{
    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $this->connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());

        $this->connection->statement('create table users (id integer primary key, email text)');
        $this->connection->statement('create table tokens (id integer primary key, user_id int, token text)');
        $this->connection->statement('create table teams (id integer primary key, name text)');
        $this->connection->statement('create table team_user (team_id int, user_id int, invite_code text)');
        $this->connection->statement('create table countries (id integer primary key)');
        $this->connection->statement('create table posts (id integer primary key, user_id int, country_id int)');
        $this->connection->table('users')->insert([
            ['id' => 1, 'email' => 'admin@example.com'],
            ['id' => 2, 'email' => 'user@example.com'],
        ]);
        $this->connection->table('tokens')->insert(['id' => 1, 'user_id' => 1, 'token' => 'secret-token']);
        $this->connection->table('teams')->insert(['id' => 1, 'name' => 'private']);
        $this->connection->table('team_user')->insert(['team_id' => 1, 'user_id' => 1, 'invite_code' => 'secret']);
        $this->connection->table('countries')->insert(['id' => 1]);
        $this->connection->table('posts')->insert(['id' => 1, 'user_id' => 1, 'country_id' => 1]);
    }

    protected function tearDown(): void
    {
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public static function operatorLikeValues(): array
    {
        return [['<>'], ['!='], ['='], ['<=>'], ['>'], ['like']];
    }

    #[DataProvider('operatorLikeValues')]
    public function testWhereRelationTreatsTheThirdArgumentAsTheValue(string $value): void
    {
        $this->assertSame(0, ShortFormUser::query()->whereRelation('tokens', 'token', $value)->count());
        $this->assertSame(
            0,
            ShortFormUser::query()->where('id', 0)->orWhereRelation('tokens', 'token', $value)->count()
        );
    }

    #[DataProvider('operatorLikeValues')]
    public function testWherePivotTreatsTheSecondArgumentAsTheValue(string $value): void
    {
        $admin = ShortFormUser::query()->find(1);

        $this->assertSame(0, $admin->r->teams()->wherePivot('invite_code', $value)->count());
        $this->assertSame(0, $admin->r->teams()->where('teams.id', 0)->orWherePivot('invite_code', $value)->count());
        $this->assertNull($admin->r->teams()->firstWhere('name', $value));
        // the pivot conditions also restrict the pivot table queries
        $this->assertSame(0, $admin->r->teams()->wherePivot('invite_code', $value)->detach());
        $this->assertSame(1, $admin->r->teams()->count());
    }

    #[DataProvider('operatorLikeValues')]
    public function testFirstWhereThroughTreatsTheSecondArgumentAsTheValue(string $value): void
    {
        $country = ShortFormCountry::query()->find(1);

        $this->assertNull($country->r->users()->firstWhere('email', $value));
        $this->assertSame('admin@example.com', $country->r->users()->firstWhere('email', 'admin@example.com')?->email);
    }

    #[DataProvider('operatorLikeValues')]
    public function testWhereNotTreatsTheSecondArgumentAsTheValue(string $value): void
    {
        $this->assertSame(2, ShortFormUser::query()->whereNot('email', $value)->count());
        $this->assertSame(2, ShortFormUser::query()->where('id', 0)->orWhereNot('email', $value)->count());
        $this->assertSame(2, $this->connection->table('users')->whereNot('email', $value)->count());
        $this->assertSame(
            2,
            $this->connection->table('users')->where('id', 0)->orWhereNot('email', $value)->count()
        );
        $this->assertSame(
            0,
            $this->connection->table('users')->where('id', 0)->orWhereAny(['email'], $value)->count()
        );
        $this->assertSame(
            0,
            $this->connection->table('users')->where('id', 0)->orWhereAll(['email'], $value)->count()
        );
    }

    public function testTheShortFormStillMatchesTheValue(): void
    {
        $admin = ShortFormUser::query()->find(1);

        $this->assertSame(
            [1],
            ShortFormUser::query()->whereRelation('tokens', 'token', 'secret-token')->pluck('id')->all()
        );
        $this->assertSame('private', $admin->r->teams()->wherePivot('invite_code', 'secret')->value('name'));
        $this->assertSame('private', $admin->r->teams()->firstWhere('name', 'private')->getAttributeValue('name'));
        $this->assertSame([2], ShortFormUser::query()->whereNot('email', 'admin@example.com')->pluck('id')->all());
        $this->assertSame(0, ShortFormUser::query()->whereNot('email', null)->where('id', 0)->count());
    }

    public function testTheExplicitOperatorFormIsUnchanged(): void
    {
        $admin = ShortFormUser::query()->find(1);

        $this->assertSame(1, ShortFormUser::query()->whereRelation('tokens', 'token', '<>', 'other')->count());
        $this->assertSame(1, ShortFormUser::query()->whereRelation('tokens', 'token', 'like', 'secret%')->count());
        $this->assertSame(1, $admin->r->teams()->wherePivot('invite_code', '!=', 'other')->count());
        $this->assertSame(1, ShortFormUser::query()->whereNot('email', 'like', 'admin%')->count());
    }

    public function testANullOperatorWithAValueMeansEquals(): void
    {
        $this->assertSame(
            'select * from "users" where "email" = ?',
            $this->connection->table('users')->where('email', null, 'foo')->toSql()
        );
        $this->assertSame(
            'select * from "users" where "email" is null',
            $this->connection->table('users')->where('email', null, null)->toSql()
        );
        $this->assertSame(
            'select * from "users" where "first" = "last"',
            $this->connection->table('users')->whereColumn('first', null, 'last')->toSql()
        );
    }
}

class ShortFormUser extends Model
{
    protected string $table = 'users';

    protected static function segregatedRelationsDefinitionMap(): array
    {
        return [
            'tokens' => fn(): HasMany => $this->hasMany(ShortFormToken::class, 'user_id', 'id'),
            'teams' => fn(): BelongsToMany => $this->belongsToMany(
                ShortFormTeam::class,
                'team_user',
                'user_id',
                'team_id',
                'id',
                'id'
            )->withPivot('invite_code'),
        ];
    }
}

class ShortFormToken extends Model
{
    protected string $table = 'tokens';
}

class ShortFormTeam extends Model
{
    protected string $table = 'teams';
}

class ShortFormCountry extends Model
{
    protected string $table = 'countries';

    protected static function segregatedRelationsDefinitionMap(): array
    {
        return [
            'users' => fn(): HasManyThrough => $this->hasManyThrough(
                ShortFormUser::class,
                ShortFormPost::class,
                'country_id',
                'id',
                'id',
                'user_id'
            ),
        ];
    }
}

class ShortFormPost extends Model
{
    protected string $table = 'posts';
}
