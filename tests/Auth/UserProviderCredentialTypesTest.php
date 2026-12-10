<?php

namespace MacropaySolutions\Kernel\Tests\Auth;

use MacropaySolutions\Kernel\Auth\DatabaseUserProvider;
use MacropaySolutions\Kernel\Auth\GenericUser;
use MacropaySolutions\Kernel\Auth\ObviousUserProvider;
use MacropaySolutions\Kernel\Database\ConnectionResolver;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\SQLiteConnection;
use MacropaySolutions\Kernel\Events\Dispatcher;
use MacropaySolutions\Kernel\Hashing\BcryptHasher;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * MySQL/MariaDB compare a string column as a number with a number: a login body {"email": 0} matched the first
 * user whose email is a word, so numbers and booleans are looked up as strings.
 */
class UserProviderCredentialTypesTest extends TestCase
{
    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new SQLiteConnection(new PDO('sqlite::memory:'), config: ['name' => 'sqlite']);
        $resolver = new ConnectionResolver(['sqlite' => $this->connection]);
        $resolver->setDefaultConnection('sqlite');
        Model::setConnectionResolver($resolver);
        Model::setEventDispatcher(new Dispatcher());
    }

    protected function tearDown(): void
    {
        Model::unsetEventDispatcher();
        Model::unsetConnectionResolver();
    }

    public function testDatabaseProviderBindsStrings(): void
    {
        $provider = new DatabaseUserProvider($this->connection, new BcryptHasher(), 'users');

        $this->assertSame(
            ['0', '1', '1.5', 'a@b.c', '0', '7'],
            $this->bindings(static fn() => $provider->retrieveByCredentials([
                'email' => 0,
                'active' => true,
                'score' => 1.5,
                'login' => 'a@b.c',
                'password' => 'ignored',
                'id' => [0, 7],
            ]))
        );
    }

    public function testObviousProviderBindsStrings(): void
    {
        $provider = new ObviousUserProvider(new BcryptHasher(), UserProviderCredentialTypesUser::class);

        $this->assertSame(
            ['0', '0', 'x'],
            $this->bindings(static fn() => $provider->retrieveByCredentials([
                'email' => 0,
                'active' => false,
                'id' => ['x'],
            ]))
        );
    }

    public function testANonScalarPasswordFailsTheCheck(): void
    {
        $hasher = new BcryptHasher(['rounds' => 4]);
        $user = new GenericUser(['id' => 1, 'password' => $hasher->make('123456')]);
        // a JSON true was checked as the password "1"
        $userWithPasswordOne = new GenericUser(['id' => 2, 'password' => $hasher->make('1')]);

        foreach (
            [
                new DatabaseUserProvider($this->connection, $hasher, 'users'),
                new ObviousUserProvider($hasher, UserProviderCredentialTypesUser::class),
            ] as $provider
        ) {
            $this->assertFalse($provider->validateCredentials($user, ['password' => ['123456']]));
            $this->assertFalse($provider->validateCredentials($user, []));
            $this->assertFalse($provider->validateCredentials($userWithPasswordOne, ['password' => true]));
            $this->assertTrue($provider->validateCredentials($userWithPasswordOne, ['password' => '1']));
            $this->assertTrue($provider->validateCredentials($user, ['password' => 123456]));
            $this->assertTrue($provider->validateCredentials($user, ['password' => '123456']));
        }
    }

    private function bindings(\Closure $callback): array
    {
        $queries = $this->connection->pretend($callback);

        return $queries[0]['bindings'] ?? [];
    }
}

class UserProviderCredentialTypesUser extends Model
{
    protected string $table = 'users';
}
