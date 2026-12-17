<?php

namespace MacropaySolutions\Kernel\Tests\Queue;

use MacropaySolutions\Kernel\Bus\Dispatcher;
use MacropaySolutions\Kernel\Config\Repository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Container\Container as ContainerContract;
use MacropaySolutions\Kernel\Contracts\Queue\Job as JobContract;
use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Obvious\ModelNotFoundException;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher as Events;
use MacropaySolutions\Kernel\Queue\CallQueuedCallable;
use MacropaySolutions\Kernel\Queue\CallQueuedHandler;
use MacropaySolutions\Kernel\Queue\Jobs\Job;
use PDO;
use PHPUnit\Framework\TestCase;

class QueueHandlerModelNotFoundTest extends TestCase
{
    public static array $handled = [];

    private ?Container $previous;

    private Container $container;

    protected function setUp(): void
    {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Events());
        $connection->statement('create table users (id integer primary key, email text)');
        $connection->table('users')->insert([['id' => 1, 'email' => 'a@x'], ['id' => 2, 'email' => 'b@x']]);

        $this->previous = Container::getInstance();
        $this->container = new Container();
        $this->container->instance('config', new Repository(['app' => ['key' => \str_repeat('k', 32)]]));
        $this->container->instance(ContainerContract::class, $this->container);
        Container::setInstance($this->container);
        self::$handled = [];
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public function testAModelNotFoundThrownByTheHandlerReachesTheWorker(): void
    {
        $job = $this->job([QueueHandlerModelNotFoundTestJob::class, 'lookup', ['id' => 7]]);

        try {
            $this->handler()->call($job, $job->payload()['data']);
            $this->fail('The exception of the handler was swallowed.');
        } catch (ModelNotFoundException) {
        }

        $this->assertNull($job->failedWith);
        $this->assertFalse($job->isDeleted());
    }

    public function testAMissingModelArgumentStillFailsTheJobWithoutRunningIt(): void
    {
        $user = QueueHandlerModelNotFoundTestUser::query()->find(2);
        $job = $this->job([QueueHandlerModelNotFoundTestJob::class, 'receive', ['user' => $user]]);
        $user->delete();

        $this->handler()->call($job, $job->payload()['data']);

        $this->assertInstanceOf(ModelNotFoundException::class, $job->failedWith);
        $this->assertSame([], self::$handled);
    }

    public function testAModelArgumentIsRestoredForTheHandler(): void
    {
        $user = QueueHandlerModelNotFoundTestUser::query()->find(1);
        $job = $this->job([QueueHandlerModelNotFoundTestJob::class, 'receive', ['user' => $user]]);

        $this->handler()->call($job, $job->payload()['data']);

        $this->assertInstanceOf(QueueHandlerModelNotFoundTestUser::class, self::$handled[0]);
        $this->assertSame('a@x', self::$handled[0]->getAttributeValue('email'));
        $this->assertTrue($job->isDeleted());
    }

    private function handler(): CallQueuedHandler
    {
        return new CallQueuedHandler(new Dispatcher($this->container), $this->container);
    }

    private function job(array $callable): QueueHandlerModelNotFoundTestQueueJob
    {
        $command = \json_encode(\get_object_vars(CallQueuedCallable::create($callable)));

        return new QueueHandlerModelNotFoundTestQueueJob($this->container, (string)\json_encode([
            'uuid' => 'u1',
            'displayName' => $callable[0] . '@' . $callable[1],
            'job' => CallQueuedHandler::class . '@call',
            'maxTries' => 5,
            'data' => ['command' => $command],
        ]));
    }
}

class QueueHandlerModelNotFoundTestUser extends Model
{
    protected string $table = 'users';
}

class QueueHandlerModelNotFoundTestJob
{
    public function lookup(int $id): void
    {
        QueueHandlerModelNotFoundTestUser::query()->findOrFail($id);
    }

    public function receive(mixed $user): void
    {
        QueueHandlerModelNotFoundTest::$handled[] = $user;
    }
}

class QueueHandlerModelNotFoundTestQueueJob extends Job implements JobContract
{
    public ?\Throwable $failedWith = null;

    public function __construct(Container $container, private string $body)
    {
        $this->container = $container;
        $this->queue = 'default';
        $this->connectionName = 'test';
    }

    public function getJobId()
    {
        return '1';
    }

    public function getRawBody()
    {
        return $this->body;
    }

    public function attempts()
    {
        return 1;
    }

    public function fail($e = null)
    {
        $this->markAsFailed();
        $this->failedWith = $e;
    }
}
