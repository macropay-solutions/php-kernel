<?php

namespace MacropaySolutions\Kernel\Tests\Queue;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Config\Repository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Database\ModelIdentifier;
use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Collection;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Encryption\Encrypter;
use MacropaySolutions\Kernel\Encryption\MissingAppKeyException;
use MacropaySolutions\Kernel\Events\Dispatcher;
use MacropaySolutions\Kernel\Queue\CallQueuedCallable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A model argument of a queued callable failed to restore (isset() was called as a function), and once it did, a
 * client array with the identifier keys (a request body passed to a job) restored any model or instantiated any class.
 */
class ModelIdentifierPayloadTest extends TestCase
{
    public static array $received = [];
    public static int $constructed = 0;

    private ?Container $previous;

    protected function setUp(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());
        $connection->statement('create table users (id integer primary key, email text)');
        $connection->table('users')->insert([['id' => 1, 'email' => 'admin@x'], ['id' => 2, 'email' => 'user@x']]);

        $this->previous = Container::getInstance();
        $container = new Container();
        $key = 'base64:' . \base64_encode(\str_repeat('k', 32));
        $container->instance('config', new Repository(['app' => ['key' => $key]]));
        Container::setInstance($container);
        self::$received = [];
        self::$constructed = 0;
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public function testModelsAndCollectionsAreRestored(): void
    {
        $this->runThroughThePayload(ModelIdentifierPayloadTestUser::query()->find(2));
        $this->runThroughThePayload(ModelIdentifierPayloadTestUser::query()->get());
        $this->runThroughThePayload(ModelIdentifierPayloadTestUser::query()->where('id', 0)->get());

        $this->assertInstanceOf(ModelIdentifierPayloadTestUser::class, self::$received[0]);
        $this->assertSame('user@x', self::$received[0]->getAttributeValue('email'));
        $this->assertInstanceOf(Collection::class, self::$received[1]);
        $this->assertSame([1, 2], self::$received[1]->modelKeys());
        $this->assertInstanceOf(Collection::class, self::$received[2]);
        $this->assertCount(0, self::$received[2]);
    }

    public function testAClientArrayWithTheIdentifierKeysStaysAnArray(): void
    {
        $forged = [
            ['self' => ModelIdentifier::class, 'class' => ModelIdentifierPayloadTestUser::class, 'id' => 1],
            ['self' => ModelIdentifier::class, 'class' => ModelIdentifierPayloadTestBoom::class, 'id' => 1],
            [
                'self' => ModelIdentifier::class,
                'class' => ModelIdentifierPayloadTestUser::class,
                'id' => 1,
                'relations' => [],
                // signed with another key
                'signature' => \hash_hmac(
                    'sha256',
                    \json_encode([ModelIdentifierPayloadTestUser::class, 1, [], null, null]),
                    ''
                ),
            ],
        ];

        foreach ($forged as $body) {
            $this->runThroughThePayload($body);
        }

        $this->assertSame($forged, self::$received);
        $this->assertSame(0, self::$constructed);
    }

    public function testAJobQueuedBeforeTheKeyChangedIsRestoredWithThePreviousKey(): void
    {
        $old = \str_repeat('a', 32);
        $new = \str_repeat('b', 32);
        Container::getInstance()->instance('encrypter', new Encrypter($old, 'aes-256-cbc'));
        $job = CallQueuedCallable::create([
            ModelIdentifierPayloadTestJob::class,
            'handle',
            ['payload' => ModelIdentifierPayloadTestUser::query()->find(2)],
        ]);
        $storable = \json_decode(\json_encode(\get_object_vars($job)), true)['storableCallable'];

        Container::getInstance()->instance('encrypter', new Encrypter($new, 'aes-256-cbc', [$old => 'aes-256-cbc']));
        CallQueuedCallable::create($storable)->handle(Container::getInstance());

        Container::getInstance()->instance('encrypter', new Encrypter($new, 'aes-256-cbc'));
        CallQueuedCallable::create($storable)->handle(Container::getInstance());

        $this->assertInstanceOf(ModelIdentifierPayloadTestUser::class, self::$received[0]);
        // without the previous key the signature is not valid
        $this->assertIsArray(self::$received[1]);
    }

    public function testTheSameKeyIsUsedWhetherTheEncrypterWasResolvedOrNot(): void
    {
        $app = new Application();
        \restore_error_handler();
        \restore_exception_handler();
        $app->configure('app');
        $app->make('config')->set('app.key', 'base64:' . \base64_encode(\str_repeat('k', 32)));
        $app->make('config')->set('app.cipher', 'aes-256-cbc');
        // queued in a process that did not use the encrypter yet
        $job = CallQueuedCallable::create([
            ModelIdentifierPayloadTestJob::class,
            'handle',
            ['payload' => ModelIdentifierPayloadTestUser::query()->find(2)],
        ]);
        $storable = \json_decode(\json_encode(\get_object_vars($job)), true)['storableCallable'];

        // handled in a process that did (cookies, encrypted jobs)
        $app->make('encrypter');
        CallQueuedCallable::create($storable)->handle($app);

        $this->assertInstanceOf(ModelIdentifierPayloadTestUser::class, self::$received[0]);
    }

    public function testWithoutAKeyNothingIsSignedOrRestored(): void
    {
        Container::setInstance(new Container());
        $forged = [
            'self' => ModelIdentifier::class,
            'class' => ModelIdentifierPayloadTestUser::class,
            'id' => 1,
            'relations' => [],
            // an empty key would sign for anyone
            'signature' => \hash_hmac(
                'sha256',
                \json_encode([ModelIdentifierPayloadTestUser::class, 1, [], null, null]),
                ''
            ),
        ];

        $this->runThroughThePayload($forged);
        $this->runThroughThePayload(['amount' => 10]);

        $this->assertSame([$forged, ['amount' => 10]], self::$received);

        $this->expectException(MissingAppKeyException::class);

        $this->runThroughThePayload(ModelIdentifierPayloadTestUser::query()->find(2));
    }

    private function runThroughThePayload(mixed $argument): void
    {
        $job = CallQueuedCallable::create([ModelIdentifierPayloadTestJob::class, 'handle', ['payload' => $argument]]);
        $payload = \json_decode(\json_encode(\get_object_vars($job)), true);

        CallQueuedCallable::create($payload['storableCallable'])->handle(Container::getInstance());
    }
}

class ModelIdentifierPayloadTestUser extends Model
{
    protected string $table = 'users';
}

class ModelIdentifierPayloadTestBoom
{
    public function __construct()
    {
        ModelIdentifierPayloadTest::$constructed++;
    }
}

class ModelIdentifierPayloadTestJob
{
    public function handle(mixed $payload): void
    {
        ModelIdentifierPayloadTest::$received[] = $payload;
    }
}
