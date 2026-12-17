<?php

namespace MacropaySolutions\Kernel\Tests\Database;

use MacropaySolutions\Kernel\Contracts\Database\ModelIdentifier;
use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\QueueEntityResolver;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher;
use MacropaySolutions\Kernel\Queue\SerializesAndRestoresModelIdentifiers;
use PDO;
use PHPUnit\Framework\TestCase;

class OrmModelSecurityFixesTest extends TestCase
{
    public static int $constructed = 0;

    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $this->connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());
        $this->connection->statement('create table orm_model_accounts (id integer primary key, name text)');
        $this->connection->statement('create table orm_model_tokens (id text primary key, name text)');
        $this->connection->table('orm_model_accounts')->insert(['id' => 7, 'name' => 'a']);
        $this->connection->table('orm_model_tokens')->insert(['id' => 'abc-uuid', 'name' => 't']);
        self::$constructed = 0;
    }

    protected function tearDown(): void
    {
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public function testUnserializeRefusesARelationClassThatIsNotAModel(): void
    {
        $model = (new OrmModelAccount())->setRawAttributes(['id' => 1]);
        $model->setRelation('x', (new OrmModelAccount())->setRawAttributes(['id' => 2]));
        $payload = \str_replace(
            's:5:"class";s:' . \strlen(OrmModelAccount::class) . ':"' . OrmModelAccount::class . '"',
            's:5:"class";s:' . \strlen(OrmModelGadget::class) . ':"' . OrmModelGadget::class . '"',
            \serialize($model)
        );

        try {
            \unserialize($payload, ['allowed_classes' => [OrmModelAccount::class]]);
            $this->fail('A relation class that is not a model was accepted.');
        } catch (\UnexpectedValueException) {
        }

        $this->assertSame(0, self::$constructed);
    }

    public function testUnserializeIgnoresUndeclaredKeys(): void
    {
        $payload = \str_replace(
            's:8:"original";',
            's:8:"injected";s:1:"x";s:8:"original";',
            \serialize((new OrmModelAccount())->setRawAttributes(['id' => 1]))
        );
        $payload = \preg_replace_callback(
            '/^O:(\d+):"([^"]+)":(\d+):/',
            static fn(array $m): string => 'O:' . $m[1] . ':"' . $m[2] . '":' . ((int)$m[3] + 1) . ':',
            $payload
        );

        $model = \unserialize($payload, ['allowed_classes' => [OrmModelAccount::class]]);

        $this->assertSame(['id' => 1], $model->getAttributes());
    }

    public function testJsonPathOfAGuardedColumnStaysGuardedWithoutAColumnListing(): void
    {
        $model = new OrmModelUnlisted();
        $model->fill(['name' => 'b', 'meta->role' => 'admin', 'META->role' => 'admin']);

        $this->assertSame(['name' => 'b'], $model->getAttributes());
    }

    public function testEnumCastRejectsAnotherEnum(): void
    {
        $this->expectException(\ValueError::class);

        (new OrmModelAccount())->setAttribute('role', OrmModelOtherEnum::Admin);
    }

    public function testQueueEntityResolverFindsTheModel(): void
    {
        $this->assertSame(7, (new QueueEntityResolver())->resolve(OrmModelAccount::class, 7)->getKey());
    }

    public function testStringKeyModelIsRestoredFromItsIdentifier(): void
    {
        $restorer = new class () {
            use SerializesAndRestoresModelIdentifiers;

            public function restore(ModelIdentifier $value): Model
            {
                return $this->restoreModel($value);
            }
        };

        $model = $restorer->restore(new ModelIdentifier(OrmModelToken::class, 'abc-uuid', [], 'sqlite'));

        $this->assertSame('t', $model->getAttribute('name'));
    }
}

enum OrmModelRoleEnum: string
{
    case User = 'user';
}

enum OrmModelOtherEnum: string
{
    case Admin = 'admin';
}

class OrmModelGadget
{
    public function __construct()
    {
        OrmModelSecurityFixesTest::$constructed++;
    }
}

class OrmModelAccount extends Model
{
    public bool $timestamps = false;
    protected string $table = 'orm_model_accounts';
    protected array $casts = ['role' => OrmModelRoleEnum::class];
}

class OrmModelToken extends Model
{
    public bool $incrementing = false;
    public bool $timestamps = false;
    protected string $table = 'orm_model_tokens';
    protected string $keyType = 'string';
}

class OrmModelUnlisted extends Model
{
    protected string $table = 'orm_model_missing_table';
    protected array $guarded = ['id', 'meta'];
}
