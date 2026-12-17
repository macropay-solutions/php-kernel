<?php

namespace MacropaySolutions\Framework;

use MacropaySolutions\Framework\Bootstrap\LoadEnvironmentVariables;
use MacropaySolutions\Framework\Console\ConsoleServiceProvider;
use MacropaySolutions\Framework\Routing\Router;
use MacropaySolutions\Kernel\Auth\Access\Gate;
use MacropaySolutions\Kernel\Auth\AuthServiceProvider;
use MacropaySolutions\Kernel\Broadcasting\BroadcastServiceProvider;
use MacropaySolutions\Kernel\Bus\BusServiceProvider;
use MacropaySolutions\Kernel\Cache\CacheServiceProvider;
use MacropaySolutions\Kernel\Config\Repository as ConfigRepository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Container\EntryNotFoundException;
use MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException;
use MacropaySolutions\Kernel\Contracts\Container\CircularDependencyException;
use MacropaySolutions\Kernel\Contracts\Foundation\Application as ApplicationContract;
use MacropaySolutions\Kernel\Cookie\CookieServiceProvider;
use MacropaySolutions\Kernel\Database\DatabaseServiceProvider;
use MacropaySolutions\Kernel\Database\MigrationServiceProvider;
use MacropaySolutions\Kernel\Encryption\EncryptionServiceProvider;
use MacropaySolutions\Kernel\Events\EventServiceProvider;
use MacropaySolutions\Kernel\Filesystem\Filesystem;
use MacropaySolutions\Kernel\Filesystem\FilesystemServiceProvider;
use MacropaySolutions\Kernel\Hashing\HashServiceProvider;
use MacropaySolutions\Kernel\Log\LogManager;
use MacropaySolutions\Kernel\Notifications\NotificationServiceProvider;
use MacropaySolutions\Kernel\Pagination\PaginationServiceProvider;
use MacropaySolutions\Kernel\Queue\QueueServiceProvider;
use MacropaySolutions\Kernel\Session\SessionServiceProvider;
use MacropaySolutions\Kernel\Support\Composer;
use MacropaySolutions\Kernel\Support\ServiceProvider;
use MacropaySolutions\Kernel\Support\Str;
use MacropaySolutions\Kernel\Translation\TranslationServiceProvider;
use MacropaySolutions\Kernel\Validation\ValidationServiceProvider;
use MacropaySolutions\Kernel\View\ViewServiceProvider;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response as PsrResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;

use function MacropaySolutions\Kernel\Filesystem\join_paths;

class Application extends Container implements ApplicationContract
{
    use Concerns\RoutesRequests;
    use Concerns\RegistersExceptionHandlers;

    /**
     * Indicates if the class aliases have been registered.
     *
     * @var bool
     */
    protected static $aliasesRegistered = false;

    /**
     * The base path of the application installation.
     *
     * @var string
     */
    protected $basePath;

    /**
     * All the loaded configuration files.
     *
     * @var array
     */
    protected $loadedConfigurations = [];

    /**
     * The loaded service providers.
     *
     * @var array
     */
    protected $loadedProviders = [];

    /**
     * The service binding methods that have been executed.
     *
     * @var array
     */
    protected $ranServiceBinders = [];

    /**
     * The custom storage path defined by the developer.
     *
     * @var string
     */
    protected $storagePath;

    /**
     * The application namespace.
     *
     * @var string
     */
    protected $namespace;

    /**
     * The Router instance.
     *
     * @var \MacropaySolutions\Framework\Routing\Router
     */
    public $router;

    /**
     * The array of terminating callbacks.
     *
     * @var callable[]
     */
    protected $terminatingCallbacks = [];

    /**
     * The registered type aliases.
     *
     * @var string[]
     */
    protected array $aliases = [
        \MacropaySolutions\Framework\Application::class => 'app',
        \MacropaySolutions\Kernel\Contracts\Foundation\Application::class => 'app',
        \MacropaySolutions\Kernel\Contracts\Auth\Factory::class => 'auth',
        \MacropaySolutions\Kernel\Contracts\Auth\Guard::class => 'auth.driver',
        \MacropaySolutions\Kernel\Auth\AuthManager::class => 'auth',
        \MacropaySolutions\Kernel\Contracts\Cache\Factory::class => 'cache',
        \MacropaySolutions\Kernel\Contracts\Cache\Repository::class => 'cache.store',
        \MacropaySolutions\Kernel\Contracts\Config\Repository::class => 'config',
        \MacropaySolutions\Kernel\Config\Repository::class => 'config',
        \MacropaySolutions\Kernel\Container\Container::class => 'app',
        \MacropaySolutions\Kernel\Contracts\Container\Container::class => 'app',
        \MacropaySolutions\Kernel\Database\ConnectionResolverInterface::class => 'db',
        \MacropaySolutions\Kernel\Database\DatabaseManager::class => 'db',
        \MacropaySolutions\Kernel\Contracts\Encryption\Encrypter::class => 'encrypter',
        \MacropaySolutions\Kernel\Encryption\Encrypter::class => 'encrypter',
        \MacropaySolutions\Kernel\Contracts\Events\Dispatcher::class => 'events',
        \MacropaySolutions\Kernel\Contracts\Filesystem\Factory::class => 'filesystem',
        \MacropaySolutions\Kernel\Contracts\Filesystem\Filesystem::class => 'filesystem.disk',
        \MacropaySolutions\Kernel\Contracts\Filesystem\Cloud::class => 'filesystem.cloud',
        \MacropaySolutions\Kernel\Contracts\Hashing\Hasher::class => 'hash',
        \MacropaySolutions\Kernel\Hashing\HashManager::class => 'hash',
        'log' => \Psr\Log\LoggerInterface::class,
        \MacropaySolutions\Kernel\Contracts\Queue\Factory::class => 'queue',
        \MacropaySolutions\Kernel\Contracts\Queue\Queue::class => 'queue.connection',
        \MacropaySolutions\Kernel\Queue\QueueManager::class => 'queue',
        \MacropaySolutions\Kernel\Redis\RedisManager::class => 'redis',
        \MacropaySolutions\Kernel\Contracts\Redis\Factory::class => 'redis',
        \MacropaySolutions\Kernel\Redis\Connections\Connection::class => 'redis.connection',
        \MacropaySolutions\Kernel\Contracts\Redis\Connection::class => 'redis.connection',
        'request' => \MacropaySolutions\Kernel\Http\Request::class,
        \MacropaySolutions\Framework\Routing\Router::class => 'router',
        \MacropaySolutions\Kernel\Contracts\Translation\Translator::class => 'translator',
        \MacropaySolutions\Framework\Routing\UrlGenerator::class => 'url',
        \MacropaySolutions\Kernel\Contracts\Validation\Factory::class => 'validator',
        \MacropaySolutions\Kernel\Contracts\View\Factory::class => 'view',
        \MacropaySolutions\Kernel\Session\SessionManager::class => 'session',
        \MacropaySolutions\Kernel\Session\Store::class => 'session.store',
        \MacropaySolutions\Kernel\Contracts\Session\Session::class => 'session.store',
        \MacropaySolutions\Kernel\Cookie\CookieJar::class => 'cookie',
        \MacropaySolutions\Kernel\Contracts\Cookie\Factory::class => 'cookie',
        \MacropaySolutions\Kernel\Contracts\Cookie\QueueingFactory::class => 'cookie',
        \MacropaySolutions\Kernel\Cache\CacheManager::class => 'cache',
        \MacropaySolutions\Kernel\Events\Dispatcher::class => 'events',
        \MacropaySolutions\Kernel\Filesystem\FilesystemManager::class => 'filesystem',
        \MacropaySolutions\Kernel\Filesystem\Filesystem::class => 'files',
        \MacropaySolutions\Kernel\Translation\Translator::class => 'translator',
        \MacropaySolutions\Kernel\Validation\Factory::class => 'validator',
        \MacropaySolutions\Kernel\View\Factory::class => 'view',
        \MacropaySolutions\Kernel\View\Compilers\TemplateCompiler::class => 'template.compiler',
        \MacropaySolutions\Kernel\View\Engines\EngineResolver::class => 'view.engine.resolver',
        \MacropaySolutions\Kernel\Contracts\Broadcasting\Factory::class =>
            \MacropaySolutions\Kernel\Broadcasting\BroadcastManager::class,
        \MacropaySolutions\Kernel\Contracts\Bus\Dispatcher::class => \MacropaySolutions\Kernel\Bus\Dispatcher::class,
        \MacropaySolutions\Kernel\Contracts\Bus\QueueingDispatcher::class =>
            \MacropaySolutions\Kernel\Bus\Dispatcher::class,
        \MacropaySolutions\Kernel\Contracts\Notifications\Dispatcher::class =>
            \MacropaySolutions\Kernel\Notifications\ChannelManager::class,
        \MacropaySolutions\Kernel\Contracts\Notifications\Factory::class =>
            \MacropaySolutions\Kernel\Notifications\ChannelManager::class,
    ];

    /**
     * The registered aliases keyed by the abstract name.
     *
     * @var array[]
     */
    protected array $abstractAliases = [
        'app' => [
            \MacropaySolutions\Framework\Application::class,
            \MacropaySolutions\Kernel\Contracts\Foundation\Application::class,
            \MacropaySolutions\Kernel\Container\Container::class,
            \MacropaySolutions\Kernel\Contracts\Container\Container::class,
        ],
        'auth' => [
            \MacropaySolutions\Kernel\Contracts\Auth\Factory::class,
            \MacropaySolutions\Kernel\Auth\AuthManager::class,
        ],
        'auth.driver' => [
            \MacropaySolutions\Kernel\Contracts\Auth\Guard::class,
        ],
        'cache' => [
            \MacropaySolutions\Kernel\Contracts\Cache\Factory::class,
            \MacropaySolutions\Kernel\Cache\CacheManager::class,
        ],
        'cache.store' => [
            \MacropaySolutions\Kernel\Contracts\Cache\Repository::class,
        ],
        'config' => [
            \MacropaySolutions\Kernel\Contracts\Config\Repository::class,
            \MacropaySolutions\Kernel\Config\Repository::class,
        ],
        'db' => [
            \MacropaySolutions\Kernel\Database\ConnectionResolverInterface::class,
            \MacropaySolutions\Kernel\Database\DatabaseManager::class,
        ],
        'encrypter' => [
            \MacropaySolutions\Kernel\Contracts\Encryption\Encrypter::class,
            \MacropaySolutions\Kernel\Encryption\Encrypter::class,
        ],
        'events' => [
            \MacropaySolutions\Kernel\Contracts\Events\Dispatcher::class,
            \MacropaySolutions\Kernel\Events\Dispatcher::class,
        ],
        'filesystem' => [
            \MacropaySolutions\Kernel\Contracts\Filesystem\Factory::class,
            \MacropaySolutions\Kernel\Filesystem\FilesystemManager::class,
        ],
        'filesystem.disk' => [
            \MacropaySolutions\Kernel\Contracts\Filesystem\Filesystem::class,
        ],
        'filesystem.cloud' => [
            \MacropaySolutions\Kernel\Contracts\Filesystem\Cloud::class,
        ],
        'hash' => [
            \MacropaySolutions\Kernel\Contracts\Hashing\Hasher::class,
            \MacropaySolutions\Kernel\Hashing\HashManager::class,
        ],
        // quirk: Key is the Interface for 'log'
        \Psr\Log\LoggerInterface::class => [
            'log',
        ],
        'queue' => [
            \MacropaySolutions\Kernel\Contracts\Queue\Factory::class,
            \MacropaySolutions\Kernel\Queue\QueueManager::class,
        ],
        'queue.connection' => [
            \MacropaySolutions\Kernel\Contracts\Queue\Queue::class,
        ],
        'redis' => [
            \MacropaySolutions\Kernel\Contracts\Redis\Factory::class,
            \MacropaySolutions\Kernel\Redis\RedisManager::class,
        ],
        'redis.connection' => [
            \MacropaySolutions\Kernel\Redis\Connections\Connection::class,
            \MacropaySolutions\Kernel\Contracts\Redis\Connection::class,
        ],
        // quirk: Key is the Request class
        \MacropaySolutions\Kernel\Http\Request::class => [
            'request',
        ],
        'router' => [
            \MacropaySolutions\Framework\Routing\Router::class,
        ],
        'translator' => [
            \MacropaySolutions\Kernel\Contracts\Translation\Translator::class,
            \MacropaySolutions\Kernel\Translation\Translator::class,
        ],
        'url' => [
            \MacropaySolutions\Framework\Routing\UrlGenerator::class,
        ],
        'validator' => [
            \MacropaySolutions\Kernel\Contracts\Validation\Factory::class,
            \MacropaySolutions\Kernel\Validation\Factory::class,
        ],
        'view' => [
            \MacropaySolutions\Kernel\Contracts\View\Factory::class,
            \MacropaySolutions\Kernel\View\Factory::class,
        ],
        'template.compiler' => [
            \MacropaySolutions\Kernel\View\Compilers\TemplateCompiler::class,
        ],
        'view.engine.resolver' => [
            \MacropaySolutions\Kernel\View\Engines\EngineResolver::class,
        ],
        'session' => [
            \MacropaySolutions\Kernel\Session\SessionManager::class,
        ],
        'session.store' => [
            \MacropaySolutions\Kernel\Session\Store::class,
            \MacropaySolutions\Kernel\Contracts\Session\Session::class,
        ],
        'cookie' => [
            \MacropaySolutions\Kernel\Cookie\CookieJar::class,
            \MacropaySolutions\Kernel\Contracts\Cookie\Factory::class,
            \MacropaySolutions\Kernel\Contracts\Cookie\QueueingFactory::class,
        ],
        'files' => [
            \MacropaySolutions\Kernel\Filesystem\Filesystem::class,
        ],
        \MacropaySolutions\Kernel\Broadcasting\BroadcastManager::class => [
            \MacropaySolutions\Kernel\Contracts\Broadcasting\Factory::class,
        ],
        \MacropaySolutions\Kernel\Bus\Dispatcher::class => [
            \MacropaySolutions\Kernel\Contracts\Bus\Dispatcher::class,
            \MacropaySolutions\Kernel\Contracts\Bus\QueueingDispatcher::class,
        ],
        \MacropaySolutions\Kernel\Notifications\ChannelManager::class => [
            \MacropaySolutions\Kernel\Contracts\Notifications\Dispatcher::class,
            \MacropaySolutions\Kernel\Contracts\Notifications\Factory::class,
        ],
    ];

    /**
     * The container's bindings.
     *
     * @see Application::aliases to handle alias changes if impacted by additions here
     * @see Application::abstractAliases to handle alias changes if impacted by additions here
     * @var array[]
     */
    protected array $bindings = [
        'config' => [
            'concrete' => [self::class, 'getConfig'],
            'shared' => true
        ],
        'composer' => [
            'concrete' => [self::class, 'getComposer'],
            'shared' => true
        ],
        'files' => [
            'concrete' => [self::class, 'getFiles'],
            'shared' => true
        ],
        LoggerInterface::class => [
            'concrete' => [self::class, 'getLogger'],
            'shared' => true
        ],
        'router' => [
            'concrete' => [self::class, 'getRouter'],
            'shared' => true
        ],
        ServerRequestInterface::class => [
            'concrete' => [self::class, 'getPsrRequest'],
            'shared' => true
        ],
        ResponseInterface::class => [
            'concrete' => [self::class, 'getPsrResponse'],
            'shared' => true
        ],
        'url' => [
            'concrete' => [self::class, 'getUrlGenerator'],
            'shared' => true
        ],
        \MacropaySolutions\Kernel\Contracts\Auth\Access\Gate::class => [
            'concrete' => [self::class, 'getGate'],
            'shared' => true
        ],
    ];

    /**
     * The available container bindings and their respective load methods.
     */
    protected array $availableBindings = [
        'auth' => 'registerAuthBindings',
        'auth.driver' => 'registerAuthBindings',
        \MacropaySolutions\Kernel\Auth\AuthManager::class => 'registerAuthBindings',
        \MacropaySolutions\Kernel\Contracts\Auth\Guard::class => 'registerAuthBindings',
        \MacropaySolutions\Kernel\Contracts\Auth\Access\Gate::class => 'registerAuthBindings',
        \MacropaySolutions\Kernel\Contracts\Broadcasting\Broadcaster::class => 'registerBroadcastingBindings',
        \MacropaySolutions\Kernel\Contracts\Broadcasting\Factory::class => 'registerBroadcastingBindings',
        \MacropaySolutions\Kernel\Broadcasting\BroadcastManager::class => 'registerBroadcastingBindings',
        \MacropaySolutions\Kernel\Contracts\Bus\Dispatcher::class => 'registerBusBindings',
        \MacropaySolutions\Kernel\Contracts\Bus\QueueingDispatcher::class => 'registerBusBindings',
        \MacropaySolutions\Kernel\Bus\Dispatcher::class => 'registerBusBindings',
        'cache' => 'registerCacheBindings',
        'cache.store' => 'registerCacheBindings',
        'cache.psr6' => 'registerCacheBindings',
        'memcached.connector' => 'registerCacheBindings',
        \MacropaySolutions\Kernel\Cache\RateLimiter::class => 'registerCacheBindings',
        \MacropaySolutions\Kernel\Contracts\Cache\Factory::class => 'registerCacheBindings',
        \MacropaySolutions\Kernel\Contracts\Cache\Repository::class => 'registerCacheBindings',
        'db' => 'registerDatabaseBindings',
        'filesystem' => 'registerFilesystemBindings',
        'filesystem.cloud' => 'registerFilesystemBindings',
        'filesystem.disk' => 'registerFilesystemBindings',
        \MacropaySolutions\Kernel\Contracts\Filesystem\Cloud::class => 'registerFilesystemBindings',
        \MacropaySolutions\Kernel\Contracts\Filesystem\Filesystem::class => 'registerFilesystemBindings',
        \MacropaySolutions\Kernel\Contracts\Filesystem\Factory::class => 'registerFilesystemBindings',
        'encrypter' => 'registerEncrypterBindings',
        \MacropaySolutions\Kernel\Contracts\Encryption\Encrypter::class => 'registerEncrypterBindings',
        'events' => 'registerEventBindings',
        \MacropaySolutions\Kernel\Contracts\Events\Dispatcher::class => 'registerEventBindings',
        'hash' => 'registerHashBindings',
        \MacropaySolutions\Kernel\Contracts\Hashing\Hasher::class => 'registerHashBindings',
        'queue' => 'registerQueueBindings',
        'queue.connection' => 'registerQueueBindings',
        'queue.worker' => 'registerQueueBindings',
        'queue.listener' => 'registerQueueBindings',
        'queue.failer' => 'registerQueueBindings',
        \MacropaySolutions\Kernel\Contracts\Queue\Factory::class => 'registerQueueBindings',
        \MacropaySolutions\Kernel\Contracts\Queue\Queue::class => 'registerQueueBindings',
        'translator' => 'registerTranslationBindings',
        'validator' => 'registerValidatorBindings',
        \MacropaySolutions\Kernel\Contracts\Validation\Factory::class => 'registerValidatorBindings',
        'view' => 'registerViewBindings',
        \MacropaySolutions\Kernel\Contracts\View\Factory::class => 'registerViewBindings',
        'view.finder' => 'registerViewBindings',
        'template.compiler' => 'registerViewBindings',
        'view.engine.resolver' => 'registerViewBindings',
        \MacropaySolutions\Kernel\View\Engines\EngineResolver::class => 'registerViewBindings',

        'session' => 'registerSessionBindings',
        'session.store' => 'registerSessionBindings',
        \MacropaySolutions\Kernel\Session\Middleware\StartSession::class => 'registerSessionBindings',

        'cookie' => 'registerCookieBindings',

        \MacropaySolutions\Kernel\Contracts\Notifications\Dispatcher::class => 'registerNotificationBindings',
        \MacropaySolutions\Kernel\Contracts\Notifications\Factory::class => 'registerNotificationBindings',
        \MacropaySolutions\Kernel\Notifications\ChannelManager::class => 'registerNotificationBindings',
    ];

    protected ConsoleServiceProvider $consoleProvider;

    /**
     * Create a new Framework application instance.
     *
     * @return void
     */
    public function __construct(?string $basePath = null)
    {
        $this->basePath = $basePath ?? (string)($this->runningInConsole() ? \getcwd() : \realpath(\getcwd() . '/../'));

        static::setBootstrapCacheFiles($this->bootstrapPath('cache'));

        if (!$this->configurationIsCached()) {
            (new LoadEnvironmentVariables($this->basePath))->bootstrap();
        }

        static::$isDevEnv = \class_exists(\MacropaySolutions\KernelDev\ServiceProvider::class);

        $this->instances['app'] = parent::$instance = $this;
        $this->registerErrorHandling();
        $this->bootstrapRouter();

        \date_default_timezone_set($this->make('config')->get('app.timezone', 'UTC'));
    }

    /**
     * Bootstrap the router instance.
     *
     * @return void
     */
    public function bootstrapRouter()
    {
        $this->router = new Router($this);
    }

    /**
     * @inheritdoc
     */
    public function environment(...$environments): mixed
    {
        $env = $this->cachedEnvironment ??= (\env('APP_ENV') ?? \config('app.env', 'production'));

        if ($environments === []) {
            return $env;
        }

        return Str::is(\is_array($first = \reset($environments)) ? $first : $environments, $env);
    }

    /**
     * Determine if the application is in the local environment.
     *
     * @return bool
     */
    public function isLocal()
    {
        return $this->environment() === 'local';
    }

    /**
     * Determine if the application is in the production environment.
     *
     * @return bool
     */
    public function isProduction()
    {
        return $this->environment() === 'production';
    }

    /**
     * Determine if the given service provider is loaded.
     *
     * @param string $provider
     * @return bool
     */
    public function providerIsLoaded(string $provider)
    {
        return isset($this->loadedProviders[$provider]);
    }

    /**
     * @inheritdoc
     */
    public function register($provider): void
    {
        if (
            $this->providerIsLoaded(
                $providerName = \is_object($provider) ? $provider::class : \ltrim($provider, '\\')
            )
        ) {
            return;
        }

        if (!$provider instanceof ServiceProvider) {
            $provider = new $provider($this);
        }

        $this->loadedProviders[$providerName] = $provider;

        $provider->register();
    }

    /**
     * Boots the registered providers.
     */
    public function boot(string|ServiceProvider ...$providers): static
    {
        if ($this->booted) {
            return $this;
        }

        static::$circularDependencyMemoryLimit =
            (int)$this->make('config')->get('app.circular_dependency_memory_limit', 0);

        foreach ($providers as $provider) {
            // if boot is not defined this call will throw.
            ($provider instanceof ServiceProvider ? $provider : (
                $this->loadedProviders[$provider] ?? new $provider($this)
            ))->boot();
        }

        $this->booted = true;

        return $this;
    }

    /**
     * @inheritdoc
     */
    protected function resolve($abstract, $parameters = [], $raiseEvents = true)
    {
        if (!\is_string($abstract)) {
            return $this->resolveArrayCallable($abstract, $parameters, $raiseEvents);
        }

        if ('' === $abstract) {
            throw new BindingResolutionException('Can\'t resolve empty string');
        }

        $abstract = $this->getAlias($abstract);

        // a resolved singleton is returned before any callback or event, so skip the deferred lookups
        if ([] === $parameters && isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $this->handleDeferredProviders($abstract);

        return $this->resolveFinalString($abstract, $parameters, $raiseEvents);
    }

    /**
     * @throws CircularDependencyException
     * @throws EntryNotFoundException
     */
    public function get(string $id): mixed
    {
        try {
            return $this->make($id);
        } catch (\Exception $e) {
            if ($this->has($id) || $e instanceof CircularDependencyException) {
                throw $e;
            }

            throw new EntryNotFoundException($id, is_int($e->getCode()) ? $e->getCode() : 0, $e);
        }
    }

    /**
     * @inheritdoc
     */
    protected function resolveWithoutAlias(string $abstract, array $parameters = [], $raiseEvents = true): mixed
    {
        $this->handleDeferredProviders($this->getAlias($abstract));

        return parent::resolveWithoutAlias($abstract, $parameters, $raiseEvents);
    }

    public function preRegisterAllAvailableBindings(): static
    {
        foreach ($this->availableBindings as $abstract => $method) {
            try {
                $this->handleDeferredProviders($this->getAlias($abstract));
            } catch (\Throwable) {
            }
        }

        return $this;
    }

    protected function handleDeferredProvidersAndReturnAlias(string $abstract): string
    {
        $alias = $this->getAlias($abstract);

        $this->handleDeferredProviders($alias);

        return $alias;
    }

    protected function handleDeferredProviders(string $alias): void
    {
        if (
            isset($this->availableBindings[$alias]) &&
            !isset($this->ranServiceBinders[$this->availableBindings[$alias]]) &&
            !$this->inBindingsOrInstances($alias)
        ) {
            $this->{$this->availableBindings[$alias]}($alias);

            $this->ranServiceBinders[$this->availableBindings[$alias]] = true;
        }
    }

    /**
     * @inheritdoc
     */
    public function has(string $id): bool
    {
        return isset($this->availableBindings[$id]) ||
            isset($this->bindings[$id]) ||
            isset($this->instances[$id]) ||
            (
                isset($this->aliases[$id]) && (
                    isset($this->availableBindings[$alias = $this->getAlias($id)]) ||
                    isset($this->bindings[$alias]) ||
                    isset($this->instances[$alias])
                )
            );
    }

    /**
     * Determine if a given offset exists.
     *
     * @param string $offset
     */
    public function offsetExists($offset): bool
    {
        return $this->has($offset);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerAuthBindings()
    {
        $this->configure('auth');
        $this->register(AuthServiceProvider::class);
    }

    public static function getGate($app)
    {
        return new Gate($app, [self::class, 'getGateUserResolver']);
    }

    public static function getGateUserResolver()
    {
        return \app()->make('auth')->userResolver()();
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerBroadcastingBindings()
    {
        $this->configure('broadcasting');
        $this->register(BroadcastServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerBusBindings()
    {
        $this->register(BusServiceProvider::class);
    }

    protected function registerNotificationBindings(): void
    {
        $this->register(NotificationServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerCacheBindings()
    {
        $this->configure('cache');
        $this->register(CacheServiceProvider::class);
    }

    public static function getComposer($app)
    {
        return new Composer($app->make('files'), $app->basePath());
    }

    public static function getConfig(self $app)
    {
        return new ConfigRepository($app->configurationIsCached() ?
            $app::getCachedFileContentsFromMemory($app::CONFIG_PHP) ?? require $app->getCachedConfigPath() :
            []);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerDatabaseBindings()
    {
        $this->configure('app');
        $this->configure('database');

        $this->register(DatabaseServiceProvider::class);
        $this->register(PaginationServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerEncrypterBindings()
    {
        $this->configure('app');
        $this->register(EncryptionServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerEventBindings()
    {
        $this->register(EventServiceProvider::class);
    }

    public static function getFiles()
    {
        return new Filesystem();
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerFilesystemBindings()
    {
        $this->configure('filesystem');
        $this->register(FilesystemServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerHashBindings()
    {
        $this->register(HashServiceProvider::class);
    }

    public static function getLogger($app)
    {
        $app->configure('logging');

        return new LogManager($app);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerQueueBindings()
    {
        $this->configure('queue');
        $this->register(QueueServiceProvider::class);
    }

    public static function getRouter($app)
    {
        return $app->router;
    }

    public static function getPsrRequest($app)
    {
        if (\class_exists(Psr17Factory::class) && \class_exists(PsrHttpFactory::class)) {
            $psr17Factory = new Psr17Factory();

            return (new PsrHttpFactory($psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory))
                ->createRequest($app->make('request'));
        }

        throw new BindingResolutionException(
            'Unable to resolve PSR request. Please install symfony/psr-http-message-bridge and nyholm/psr7.'
        );
    }

    public static function getPsrResponse()
    {
        if (\class_exists(PsrResponse::class)) {
            return new PsrResponse();
        }

        throw new BindingResolutionException('Unable to resolve PSR response. Please install nyholm/psr7.');
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerTranslationBindings()
    {
        $this->configure('app');
        $this->instance('path.lang', $this->getLanguagePath());
        $this->register(TranslationServiceProvider::class);
    }

    /**
     * Get the path to the application's language files.
     *
     * @return string
     */
    protected function getLanguagePath()
    {
        if (is_dir($langPath = $this->basePath() . '/resources/lang')) {
            return $langPath;
        } else {
            return __DIR__ . '/../resources/lang';
        }
    }

    public static function getUrlGenerator($app)
    {
        $return = new Routing\UrlGenerator($app);

        if (\str_starts_with($app->make('config')->get('app.url'), 'https://')) {
            $return->forceScheme('https');
        }

        return $return;
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerValidatorBindings()
    {
        $this->register(ValidationServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerViewBindings()
    {
        $this->configure('view');
        $this->register(ViewServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerSessionBindings()
    {
        $this->configure('session');
        $this->register(SessionServiceProvider::class);
    }

    /**
     * Register container bindings for the application.
     *
     * @return void
     */
    protected function registerCookieBindings()
    {
        $this->configure('session');
        $this->register(CookieServiceProvider::class);
    }

    /**
     * Load a configuration file into the application.
     *
     * @param string $name
     * @return void
     */
    public function configure($name): void
    {
        if ($this->configurationIsCached()) {
            return;
        }

        if (isset($this->loadedConfigurations[$name])) {
            return;
        }

        $this->loadedConfigurations[$name] = true;

        if ('' !== (string)($path = $this->getConfigurationPath($name))) {
            $this->make('config')->set($name, require $path);
        }
    }

    /**
     * Get the path to the given configuration file.
     *
     * If no name is provided, then we'll return the path to the config folder.
     *
     * @param string|null $name
     * @return string|null
     */
    public function getConfigurationPath($name = null)
    {
        if (!$name) {
            $appConfigDir = $this->basePath('config') . DIRECTORY_SEPARATOR;

            if (file_exists($appConfigDir)) {
                return $appConfigDir;
            }

            if (file_exists($path = __DIR__ . '/../config/')) {
                return $path;
            }

            return null;
        }

        $appConfigPath = $this->basePath('config') . DIRECTORY_SEPARATOR . $name . '.php';

        if (file_exists($appConfigPath)) {
            return $appConfigPath;
        }

        if (file_exists($path = __DIR__ . '/../config/' . $name . '.php')) {
            return $path;
        }

        return null;
    }

    /**
     * Register the aliases for the application.
     *
     * @param array $userAliases
     * @return void
     */
    public function withAliases($userAliases = [])
    {
        $defaults = [];

        if (!static::$aliasesRegistered) {
            static::$aliasesRegistered = true;

            $merged = array_merge($defaults, $userAliases);

            foreach ($merged as $original => $alias) {
                if (!class_exists($alias)) {
                    class_alias($original, $alias);
                }
            }
        }
    }

    /**
     * Get the path to the application "app" directory.
     *
     * @return string
     */
    public function path()
    {
        return $this->basePath . DIRECTORY_SEPARATOR . 'app';
    }

    /**
     * Get the base path for the application.
     *
     * @param string $path
     * @return string
     */
    public function basePath($path = '')
    {
        return $this->basePath . ((string)$path !== '' ? DIRECTORY_SEPARATOR . $path : $path);
    }

    /**
     * Get the path to the application configuration files.
     *
     * @param string $path
     * @return string
     */
    public function configPath($path = '')
    {
        return $this->basePath . DIRECTORY_SEPARATOR . 'config' . ($path ? DIRECTORY_SEPARATOR . $path : $path);
    }

    /**
     * Get the path to the database directory.
     *
     * @param string $path
     * @return string
     */
    public function databasePath($path = '')
    {
        return $this->basePath . DIRECTORY_SEPARATOR . 'database' . ($path ? DIRECTORY_SEPARATOR . $path : $path);
    }

    /**
     * Get the path to the language files.
     *
     * @param string $path
     * @return string
     */
    public function langPath($path = '')
    {
        return $this->getLanguagePath() . ($path != '' ? DIRECTORY_SEPARATOR . $path : '');
    }

    /**
     * Get the storage path for the application.
     *
     * @param string|null $path
     * @return string
     */
    public function storagePath($path = '')
    {
        return ($this->storagePath ?: $this->basePath . DIRECTORY_SEPARATOR . 'storage') .
            ($path ? DIRECTORY_SEPARATOR . $path : $path);
    }

    /**
     * Set the storage directory.
     *
     * @param string $path
     * @return $this
     */
    public function useStoragePath($path)
    {
        $this->storagePath = $path;

        $this->instance('path.storage', $path);

        return $this;
    }

    /**
     * Get the path to the resources directory.
     *
     * @param string|null $path
     * @return string
     */
    public function resourcePath($path = '')
    {
        return $this->basePath . DIRECTORY_SEPARATOR . 'resources' . ($path ? DIRECTORY_SEPARATOR . $path : $path);
    }

    /**
     * Determine if the application is running in the console.
     *
     * @return bool
     */
    public function runningInConsole()
    {
        return \PHP_SAPI === 'cli' || \PHP_SAPI === 'phpdbg';
    }

    /**
     * Determine if we are running unit tests.
     *
     * @return bool
     */
    public function runningUnitTests()
    {
        return $this->environment() === 'testing';
    }

    /**
     * Prepare the application to execute a console command.
     *
     * @return void
     */
    public function prepareForConsoleCommand()
    {
        $this->consoleProvider = new ConsoleServiceProvider($this);

        if ($this->commandsAreCached()) {
            $this->registerLazyAvailableBindings();

            return;
        }

        $this->make('cache');
        $this->make('queue');

        $this->configure('database');

        $this->register(MigrationServiceProvider::class);
        $this->register($this->consoleProvider);

        if (static::$isDevEnv) {
            $this->registerDevConsoleProviders();
        }
    }

    public function __call(string $method, array $parameters)
    {
        $abstract = \reset($parameters);

        if (
            !isset($this->availableBindings[$abstract]) ||
            $this->availableBindings[$abstract] !== $method
        ) {
            throw new \BadMethodCallException(
                static::class . '::' . $method . ' not found.'
            );
        }

        if (!$this->providerIsLoaded($this->consoleProvider::class)) {
            $this->configure('database');
            $this->register($this->consoleProvider);
        }

        $this->consoleProvider->registerCommand($abstract);
    }

    public function registerMigrationServiceProvider()
    {
        $this->configure('database');
        $this->register(MigrationServiceProvider::class);
    }

    /**
     * Get the application namespace.
     *
     * @return string
     *
     * @throws \RuntimeException
     */
    public function getNamespace()
    {
        if (!is_null($this->namespace)) {
            return $this->namespace;
        }

        $composer = json_decode(file_get_contents(base_path('composer.json')), true);

        foreach ((array)data_get($composer, 'autoload.psr-4') as $namespace => $path) {
            foreach ((array)$path as $pathChoice) {
                if (realpath(app()->path()) == realpath(base_path() . DIRECTORY_SEPARATOR . $pathChoice)) {
                    return $this->namespace = $namespace;
                }
            }
        }

        throw new RuntimeException('Unable to detect application namespace.');
    }

    /**
     * Flush the container of all bindings and resolved instances.
     *
     * @return void
     */
    public function flush()
    {
        parent::flush();

        $this->middleware = [];
        $this->currentRoute = [];
        $this->loadedProviders = [];
        $this->routeMiddleware = [];
        $this->reboundCallbacks = [];
        $this->resolvingCallbacks = [];
        $this->availableBindings = [];
        $this->ranServiceBinders = [];
        $this->loadedConfigurations = [];
        $this->afterResolvingCallbacks = [];
        $this->beforeResolvingAliasWordCallables = [];
        $this->resolvingAliasWordCallables = [];
        $this->afterResolvingAliasWordCallables = [];

        $this->router = null;
        $this->dispatcher = null;
        static::$instance = null;
        static::$aliasesRegistered = false;
    }

    /**
     * Get the current application locale.
     *
     * @return string
     */
    public function getLocale()
    {
        return $this->make('config')->get('app.locale');
    }

    /**
     * Get the current application fallback locale.
     *
     * @return string
     */
    public function getFallbackLocale()
    {
        return $this->make('config')->get('app.fallback_locale');
    }

    /**
     * Set the current application locale.
     *
     * @param string $locale
     * @return void
     */
    public function setLocale($locale)
    {
        $this->make('config')->set('app.locale', $locale);
        $this->make('translator')->setLocale($locale);
    }

    /**
     * Determine if application locale is the given locale.
     *
     * @param string $locale
     * @return bool
     */
    public function isLocale($locale)
    {
        return $this->getLocale() == $locale;
    }

    /**
     * Register a terminating callback with the application.
     *
     * @param callable|string $callback
     * @return $this
     */
    public function terminating($callback)
    {
        $this->terminatingCallbacks[] = $callback;

        return $this;
    }

    /**
     * Terminate the application.
     *
     * @return void
     */
    public function terminate()
    {
        $index = 0;

        while ($index < count($this->terminatingCallbacks)) {
            $this->call($this->terminatingCallbacks[$index]);

            $index++;
        }
    }

    public function getAvailableBindings(): array
    {
        return $this->availableBindings;
    }

    /**
     * @inheritDoc
     */
    public function bootstrapPath($path = ''): string
    {
        return join_paths($this->basePath('bootstrap'), $path);
    }

    /**
     * @inheritDoc
     */
    public function publicPath($path = ''): string
    {
        return join_paths($this->basePath('public'), $path);
    }

    /**
     * @inheritDoc
     */
    public function hasDebugModeEnabled(): bool
    {
        return (bool)$this->make('config')->get('app.debug');
    }

    /**
     * @inheritDoc
     */
    public function resolveProvider($provider)
    {
        return new $provider($this);
    }

    /**
     * @inheritDoc
     */
    public function getProviders($provider): array
    {
        $name = \is_string($provider) ? $provider : \get_class($provider);

        $result = [];

        foreach ($this->loadedProviders as $loadedProvider) {
            if ($loadedProvider instanceof $name) {
                $result[] = $loadedProvider;
            }
        }

        return $result;
    }

    /**
     * Get the fully qualified path to the environment file.
     */
    public function environmentFilePath(): string
    {
        return $this->basePath('.env');
    }

    protected function registerLazyAvailableBindings(): void
    {
        $this->availableBindings += (static::getCachedFileContentsFromMemory(static::COMMANDS_BINDINGS_PHP)
            ?? (static::issetBootstrapCacheFileKey(static::COMMANDS_BINDINGS_PHP) ?
                require $this->getCachedCommandsBindingsPath() :
                $this->getLazyAvailableBindings()));

        if (static::$isDevEnv) {
            $this->configure('database');
            $this->registerDevConsoleProviders();
        }
    }

    /**
     * The console bindings registered on demand: the migration ones and one per command of the console provider.
     */
    public function getLazyAvailableBindings(): array
    {
        $bindings = [];

        foreach ((new MigrationServiceProvider($this))->provides() as $key) {
            $bindings[$key] = 'registerMigrationServiceProvider';
        }

        foreach ($this->consoleProvider->provides() as $key) {
            $bindings[$key] = '__call' . \hash('xxh3', $key);
        }

        return $bindings;
    }

    protected function registerDevConsoleProviders(): void
    {
        $this->register(\MacropaySolutions\KernelDev\ServiceProvider::class);
    }
}
