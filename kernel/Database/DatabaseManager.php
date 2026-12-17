<?php

namespace MacropaySolutions\Kernel\Database;

use Doctrine\DBAL\Types\Type;
use InvalidArgumentException;
use MacropaySolutions\Kernel\Database\Connectors\ConnectionFactory;
use MacropaySolutions\Kernel\Database\Events\ConnectionEstablished;
use MacropaySolutions\Kernel\Support\Arr;
use MacropaySolutions\Kernel\Support\ConfigurationUrlParser;
use MacropaySolutions\Kernel\Support\Str;
use MacropaySolutions\Kernel\Macroable\Contracts\Macroable;
use PDO;
use RuntimeException;

/**
 * @mixin \MacropaySolutions\Kernel\Database\Connection
 */
class DatabaseManager implements ConnectionResolverInterface, Macroable
{
    use \MacropaySolutions\Framework\Traitables\MacropaySolutionsKernelDatabaseDatabaseManager {
        __call as macroCall;
    }

    /**
     * The application instance.
     *
     * @var \MacropaySolutions\Kernel\Contracts\Foundation\Application
     */
    protected $app;

    /**
     * The database connection factory instance.
     *
     * @var \MacropaySolutions\Kernel\Database\Connectors\ConnectionFactory
     */
    protected $factory;

    /**
     * The active connection instances.
     *
     * @var array<string, \MacropaySolutions\Kernel\Database\Connection>
     */
    protected $connections = [];

    /**
     * The custom connection resolvers.
     *
     * @var array<string, callable>
     */
    protected $extensions = [];

    /**
     * The callback to be executed to reconnect to a database.
     *
     * @var callable
     */
    protected $reconnector;

    /**
     * The custom Doctrine column types.
     *
     * @var array<string, array>
     */
    protected $doctrineTypes = [];

    protected array $runtimeConfigurations = [];

    /**
     * Create a new database manager instance.
     *
     * @param \MacropaySolutions\Kernel\Contracts\Foundation\Application $app
     * @param \MacropaySolutions\Kernel\Database\Connectors\ConnectionFactory $factory
     * @return void
     */
    public function __construct($app, ConnectionFactory $factory)
    {
        $this->app = $app;
        $this->factory = $factory;

        $this->reconnector = function ($connection) {
            // reconnect() returns a new connection object when this one is no longer held (purged):
            // without its PDO, this connection kept the dead one
            $fresh = $this->reconnect($connection->getNameWithReadWriteType());

            if ($fresh !== $connection) {
                $connection->setPdo($fresh->getRawPdo())->setReadPdo($fresh->getRawReadPdo());
            }
        };
    }

    /**
     * Get a database connection instance.
     *
     * @param string|null $name
     * @return \MacropaySolutions\Kernel\Database\Connection
     */
    public function connection($name = null)
    {
        [$database, $type] = $this->parseConnectionName($name);

        $name = $name ?: $database;

        // If we haven't created this connection, we'll create it based on the config
        // provided in the application. Once we've created the connections we will
        // set the "fetch mode" for PDO which determines the query return types.
        if (!isset($this->connections[$name])) {
            $this->connections[$name] = $this->configure(
                $this->makeConnection($database),
                $type
            );

            $this->dispatchConnectionEstablishedEvent($this->connections[$name]);
        }

        return $this->connections[$name];
    }

    /**
     * Get a database connection instance from the given configuration.
     *
     * @param string $name
     * @param array $config
     * @param bool $force
     * @return \MacropaySolutions\Kernel\Database\ConnectionInterface
     */
    public function connectUsing(string $name, array $config, bool $force = false)
    {
        if ($force) {
            $this->purge($name);
        }

        if (isset($this->connections[$name])) {
            throw new RuntimeException(
                "Cannot establish connection [$name] because another connection with that name already exists."
            );
        }

        $connection = $this->configure(
            $this->factory->make($config, $name),
            null
        );

        $this->runtimeConfigurations[$name] = $config;

        $this->dispatchConnectionEstablishedEvent($connection);

        return tap($connection, fn($connection) => $this->connections[$name] = $connection);
    }

    /**
     * Parse the connection into an array of the name and read / write type.
     *
     * @param string $name
     * @return array
     */
    protected function parseConnectionName($name)
    {
        $name = $name ?: $this->getDefaultConnection();

        return Str::endsWith($name, ['::read', '::write'])
            ? explode('::', $name, 2) : [$name, null];
    }

    /**
     * Make the database connection instance.
     *
     * @param string $name
     * @return \MacropaySolutions\Kernel\Database\Connection
     */
    protected function makeConnection($name)
    {
        $config = $this->configuration($name);

        // First we will check by the connection name to see if an extension has been
        // registered specifically for that connection. If it has we will call the
        // Closure and pass it the config allowing it to resolve the connection.
        if (isset($this->extensions[$name])) {
            return call_user_func($this->extensions[$name], $config, $name);
        }

        // Next we will check to see if an extension has been registered for a driver
        // and will call the Closure if so, which allows us to have a more generic
        // resolver for the drivers themselves which applies to all connections.
        if (isset($this->extensions[$driver = $config['driver']])) {
            return call_user_func($this->extensions[$driver], $config, $name);
        }

        return $this->factory->make($config, $name);
    }

    /**
     * Get the configuration for a connection.
     *
     * @param string $name
     * @return array
     *
     * @throws \InvalidArgumentException
     */
    protected function configuration($name)
    {
        $name = $name ?: $this->getDefaultConnection();

        if (isset($this->runtimeConfigurations[$name])) {
            return (new ConfigurationUrlParser())->parseConfiguration($this->runtimeConfigurations[$name]);
        }

        // To get the database connection configuration, we will just pull each of the
        // connection configurations and get the configurations for the given name.
        // If the configuration doesn't exist, we'll throw an exception and bail.
        $connections = $this->app->make('config')->get('database.connections');

        if (is_null($config = Arr::get($connections, $name))) {
            throw new InvalidArgumentException("Database connection [{$name}] not configured.");
        }

        return (new ConfigurationUrlParser())
            ->parseConfiguration($config);
    }

    /**
     * Prepare the database connection instance.
     *
     * @param \MacropaySolutions\Kernel\Database\Connection $connection
     * @param string $type
     * @return \MacropaySolutions\Kernel\Database\Connection
     */
    protected function configure(Connection $connection, $type)
    {
        $connection = $this->setPdoForType($connection, $type)->setReadWriteType($type);

        // First we'll set the fetch mode and a few other dependencies of the database
        // connection. This method basically just configures and prepares it to get
        // used by the application. Once we're finished we'll return it back out.
        if ($this->app->has('events')) {
            $connection->setEventDispatcher($this->app->make('events'));
        }

        if ($this->app->bound('db.transactions')) {
            $connection->setTransactionManager($this->app->make('db.transactions'));
        }

        // Here we'll set a reconnector callback. This reconnector can be any callable
        // so we will set a Closure to reconnect from this manager with the name of
        // the connection, which will allow us to reconnect from the connections.
        $connection->setReconnector($this->reconnector);

        $this->registerConfiguredDoctrineTypes($connection);

        return $connection;
    }

    /**
     * Dispatch the ConnectionEstablished event if the event dispatcher is available.
     *
     * @param \MacropaySolutions\Kernel\Database\Connection $connection
     * @return void
     */
    protected function dispatchConnectionEstablishedEvent(Connection $connection)
    {
        if (!$this->app->bound('events')) {
            return;
        }

        $this->app->make('events')->dispatch(
            new ConnectionEstablished($connection)
        );
    }

    /**
     * Prepare the read / write mode for database connection instance.
     *
     * @param \MacropaySolutions\Kernel\Database\Connection $connection
     * @param string|null $type
     * @return \MacropaySolutions\Kernel\Database\Connection
     */
    protected function setPdoForType(Connection $connection, $type = null)
    {
        if ($type === 'read') {
            $connection->setPdo($connection->getReadPdo());
        } elseif ($type === 'write') {
            $connection->setReadPdo($connection->getPdo());
        }

        return $connection;
    }

    /**
     * Register custom Doctrine types with the connection.
     *
     * @param \MacropaySolutions\Kernel\Database\Connection $connection
     * @return void
     */
    protected function registerConfiguredDoctrineTypes(Connection $connection): void
    {
        foreach ($this->app->make('config')->get('database.dbal.types', []) as $name => $class) {
            $this->registerDoctrineType($class, $name, $name);
        }

        foreach ($this->doctrineTypes as $name => [$type, $class]) {
            $connection->registerDoctrineType($class, $name, $type);
        }
    }

    /**
     * Register a custom Doctrine type.
     *
     * @param string $class
     * @param string $name
     * @param string $type
     * @return void
     *
     * @throws \Doctrine\DBAL\Exception
     * @throws \RuntimeException
     */
    public function registerDoctrineType(string $class, string $name, string $type): void
    {
        if (!class_exists('Doctrine\DBAL\Connection')) {
            throw new RuntimeException(
                'Registering a custom Doctrine type requires Doctrine DBAL (doctrine/dbal).'
            );
        }

        if (!Type::hasType($name)) {
            Type::addType($name, $class);
        }

        $this->doctrineTypes[$name] = [$type, $class];
    }

    /**
     * Disconnect from the given database and remove from local cache.
     *
     * @param string|null $name
     * @return void
     */
    public function purge($name = null)
    {
        $name = $name ?: $this->getDefaultConnection();

        $this->disconnect($name);

        unset($this->connections[$name], $this->runtimeConfigurations[$name]);
    }

    /**
     * Disconnect from the given database.
     *
     * @param string|null $name
     * @return void
     */
    public function disconnect($name = null)
    {
        if (isset($this->connections[$name = $name ?: $this->getDefaultConnection()])) {
            $this->connections[$name]->disconnect();
        }
    }

    /**
     * Reconnect to the given database.
     *
     * @param string|null $name
     * @return \MacropaySolutions\Kernel\Database\Connection
     */
    public function reconnect($name = null)
    {
        $this->disconnect($name = $name ?: $this->getDefaultConnection());

        if (!isset($this->connections[$name])) {
            return $this->connection($name);
        }

        return $this->refreshPdoConnections($name);
    }

    /**
     * Set the default database connection for the callback execution.
     *
     * @param string $name
     * @param callable $callback
     * @return mixed
     */
    public function usingConnection($name, callable $callback)
    {
        $previousName = $this->getDefaultConnection();

        $this->setDefaultConnection($name);

        // restored when the callback throws too: the following queries used the other connection
        try {
            return $callback();
        } finally {
            $this->setDefaultConnection($previousName);
        }
    }

    /**
     * Refresh the PDO connections on a given connection.
     *
     * @param string $name
     * @return \MacropaySolutions\Kernel\Database\Connection
     */
    protected function refreshPdoConnections($name)
    {
        [$database, $type] = $this->parseConnectionName($name);

        $fresh = $this->configure(
            $this->makeConnection($database),
            $type
        );

        return $this->connections[$name]
            ->setPdo($fresh->getRawPdo())
            ->setReadPdo($fresh->getRawReadPdo());
    }

    /**
     * Get the default connection name.
     *
     * @return string
     */
    public function getDefaultConnection()
    {
        return $this->app->make('config')->get('database.default');
    }

    /**
     * Set the default connection name.
     *
     * @param string $name
     * @return void
     */
    public function setDefaultConnection($name)
    {
        $this->app->make('config')->set('database.default', $name);
    }

    /**
     * Get all the support drivers.
     *
     * @return string[]
     */
    public function supportedDrivers()
    {
        return ['mysql', 'mariadb', 'pgsql', 'sqlite', 'sqlsrv'];
    }

    /**
     * Get all the drivers that are actually available.
     *
     * @return string[]
     */
    public function availableDrivers()
    {
        return array_intersect(
            $this->supportedDrivers(),
            str_replace('dblib', 'sqlsrv', PDO::getAvailableDrivers())
        );
    }

    /**
     * Register an extension connection resolver.
     *
     * @param string $name
     * @param callable $resolver
     * @return void
     */
    public function extend($name, callable $resolver)
    {
        $this->extensions[$name] = $resolver;
    }

    /**
     * Remove an extension connection resolver.
     *
     * @param string $name
     * @return void
     */
    public function forgetExtension($name)
    {
        unset($this->extensions[$name]);
    }

    /**
     * Return all the created connections.
     *
     * @return array<string, \MacropaySolutions\Kernel\Database\Connection>
     */
    public function getConnections()
    {
        return $this->connections;
    }

    /**
     * Set the database reconnector callback.
     *
     * @param callable $reconnector
     * @return void
     */
    public function setReconnector(callable $reconnector)
    {
        $this->reconnector = $reconnector;
    }

    /**
     * Set the application instance used by the manager.
     *
     * @param \MacropaySolutions\Kernel\Contracts\Foundation\Application $app
     * @return $this
     */
    public function setApplication($app)
    {
        $this->app = $app;

        return $this;
    }

    /**
     * Dynamically pass methods to the default connection.
     */
    public function fwd(): \MacropaySolutions\Kernel\Database\Connection
    {
        return $this->connection();
    }

    public function __call(string $method, array $parameters): mixed
    {
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $parameters);
        }

        return $this->connection()->$method(...$parameters);
    }
}
