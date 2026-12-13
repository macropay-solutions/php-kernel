<?php

namespace MacropaySolutions\Kernel\Container;

use ArrayAccess;
use Composer\InstalledVersions;
use Exception;
use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException;
use MacropaySolutions\Kernel\Contracts\Container\CircularDependencyException;
use MacropaySolutions\Kernel\Contracts\Container\Container as ContainerContract;
use MacropaySolutions\Kernel\Contracts\Foundation\CachesConfiguration;
use MacropaySolutions\Kernel\Contracts\Foundation\CachesRoutes;
use ReflectionException;

class Container implements ArrayAccess, ContainerContract, CachesConfiguration, CachesRoutes
{
    /**
     * The Kernel-Framework version.
     *
     * @var string
     */
    public const VERSION = '1.x.x';

    /**
     * Indicates if the application has "booted".
     */
    protected bool $booted = false;

    /**
     * Override this in your \App\Application with true if you need/want
     */
    public const DEFAULT_PARAMETER_TAKES_PRECEDENCE_WHEN_AUTOWIRING = false;
    public const MERGED_CACHED_FILES_PHP = 'merged-cached-files.php';
    public const SERVICES_PHP = 'services.php';
    public const CONFIG_PHP = 'config.php';
    public const ROUTES_PHP = 'routes-v8.php';
    public const FAST_ROUTES_PHP = 'fast_routes.php';
    public const AUTOWIRING_PHP = 'autowiring.php';
    public const RESOLVING_EVENTS_PHP = 'resolving-events.php';
    public const EVENTS_PHP = 'events.php';
    public const OBSERVERS_PHP = 'observers.php';
    public const COMMANDS_PHP = 'commands.php';
    public const COMMANDS_BINDINGS_PHP = 'commands-bindings.php';
    public const TAGGED_CACHE_TTL_CAP_SECONDS = 7200;

    /**
     * The current globally available container (if any).
     */
    protected static $instance;

    /**
     * Limit of extra memory used to detect circular dependencies when resolving an abstract from container (bytes)
     */
    protected static int $circularDependencyMemoryLimit = 0;


    /**
     * Merged cached files from bootstrap/cache
     */
    protected static ?array $bootstrapCachedFiles = null;

    /**
     * Map with memory in bytes used before resolving the abstract from container
     * Map with count for resolving the abstract from container
     */
    protected array $monitorResolvingAbstractMap = [];

    /**
     * An array of the types that have been resolved.
     *
     * @var bool[]
     */
    protected $resolved = [];

    /**
     * The container's bindings.
     *
     * @see Application::aliases to handle alias changes if impacted by additions here
     * @see Application::abstractAliases to handle alias changes if impacted by additions here
     * @var array[]
     */
    protected array $bindings = [
//        \MacropaySolutions\Kernel\Http\Request::class => [
//            'concrete' => [Class::class, 'resolve'], // static callable
//            'shared' => false
//        ],
    ];

    /**
     * Deferred macros as [MacroableClass::class => ['macroName' => [Factory::class, 'staticMethod']]].
     * Nothing is registered at boot: macro:cache compiles them, and without the compiled traits the
     * Macroable trait looks them up on the first call.
     */
    protected array $deferredMacros = [];

    /**
     * The container's method bindings.
     *
     * @var callable[]
     */
    protected $methodBindings = [];

    /**
     * The container's shared instances.
     *
     * @var object[]
     */
    protected $instances = [];

    /**
     * The container's scoped instances.
     *
     * @var array
     */
    protected $scopedInstances = [];

    /**
     * The registered type aliases.
     *
     * @var string[]
     */
    protected array $aliases = [];

    /**
     * The registered aliases keyed by the abstract name.
     *
     * @var array[]
     */
    protected array $abstractAliases = [];

    /**
     * @var string[]
     */
    protected array $alreadyRetrievedAliases = [];

    /**
     * The extension closures for services.
     *
     * @var array[]
     */
    protected $extenders = [];

    /**
     * All the registered tags.
     *
     * @var array[]
     */
    protected $tags = [];

    /**
     * All the registered rebound callbacks.
     *
     * @var array[]
     */
    protected array $reboundCallbacks = [];

    /**
     * All the global before resolving callbacks.
     *
     * @var callable[]
     */
    protected array $globalBeforeResolvingCallbacks = [];

    /**
     * All the global resolving callbacks.
     *
     * @var callable[]
     */
    protected array $globalResolvingCallbacks = [];

    /**
     * All the global after resolving callbacks.
     *
     * @var callable[]
     */
    protected array $globalAfterResolvingCallbacks = [];

    /**
     * All the before resolving callbacks by class type.
     *
     * @var array[]
     */
    protected $beforeResolvingCallbacks = [];

    /**
     * All the resolving callbacks by class type.
     *
     * @var array[]
     */
    protected $resolvingCallbacks = [];

    /**
     * All the after resolving callbacks by class type.
     *
     * @var array[]
     */
    protected $afterResolvingCallbacks = [];

    /**
     * All the before resolving callables by alias word.
     */
    protected array $beforeResolvingAliasWordCallables = [];

    /**
     * All the resolving callables by alias word.
     */
    protected array $resolvingAliasWordCallables = [];

    /**
     * All the after resolving callables by alias word.
     */
    protected array $afterResolvingAliasWordCallables = [];

    protected ?string $cachedEnvironment = null;
    protected static bool $isDevEnv = false;

    public static function isDevEnv(): bool
    {
        return static::$isDevEnv;
    }

    public function getDeferredMacros(): array
    {
        return $this->deferredMacros;
    }

    public function isBooted(): bool
    {
        return $this->booted;
    }

    public static function getAbstractToTypeOfResolvingCallbacksEventsAsKeys(): array
    {
        return static::getCachedFileContentsFromMemory(static::RESOLVING_EVENTS_PHP) ?? [];
    }

    /**
     * Get the version number of the application.
     */
    public function version(): string
    {
        try {
            return InstalledVersions::getPrettyVersion('macropay-solutions/php-kernel');
        } catch (\Throwable) {
            return static::VERSION;
        }
    }

    /**
     * Determine if the given abstract type has been bound.
     *
     * @param string $abstract
     * @return bool
     */
    public function bound($abstract)
    {
        return $this->inBindingsOrInstances($abstract) || isset($this->aliases[$abstract]);
    }

    public function inBindingsOrInstances(string $abstract): bool
    {
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }

    /**
     * {@inheritdoc}
     */
    public function has(string $id): bool
    {
        return $this->bound($id);
    }

    /**
     * Determine if the given abstract type has been resolved.
     */
    public function resolved(string $abstract): bool
    {
        $abstract = $this->getAlias($abstract);

        return isset($this->resolved[$abstract]) ||
            isset($this->instances[$abstract]);
    }

    /**
     * Determine if a given type is shared.
     *
     * @param string $abstract
     * @return bool
     */
    public function isShared($abstract)
    {
        return isset($this->instances[$abstract]) || $this->isBoundAsShared($abstract);
    }

    /**
     * Determine if a given type is bound shared.
     *
     * @param string $abstract
     * @return bool
     */
    public function isBoundAsShared($abstract)
    {
        return isset($this->bindings[$abstract]['shared']) && $this->bindings[$abstract]['shared'] === true;
    }

    /**
     * Determine if a given string is an alias.
     */
    public function isAlias(string $name): bool
    {
        return isset($this->aliases[$name]);
    }

    /**
     * Register a binding with the container.
     *
     * Explicit bindings accept a class FQN string or a static array callable (e.g. [Factory::class, 'make']).
     * Array callables MUST use a class string as element 0 to remain state-free and memory-friendly under OPcache.
     */
    public function bind(string $abstract, array|string|null $concrete = null, bool $shared = false): void
    {
        if (isset($this->aliases[$abstract])) {
            throw new \LogicException('Cannot bind to alias \'' . $abstract . '\'. Bind directly to root target [' .
                $this->getAlias($abstract) . '].');
        }

        $this->dropStaleInstances($abstract);

        $this->bindings[$abstract] = ['concrete' => $concrete ?? $abstract, 'shared' => $shared];

        // If the abstract type was already resolved in this container we'll fire the
        // rebound listener so that any objects which have already gotten resolved
        // can have their copy of the object updated via the listener callbacks.
        if ($this->resolved($abstract)) {
            $this->rebound($abstract);
        }
    }

    /**
     * Determine if the container has a method binding.
     *
     * @param string $method
     * @return bool
     */
    public function hasMethodBinding($method)
    {
        return isset($this->methodBindings[$method]);
    }

    public function hasMethodBindings(): bool
    {
        return [] !== $this->methodBindings;
    }

    /**
     * Bind a callback to resolve with Container::call.
     */
    public function bindMethod(array|string $method, array $callback): void
    {
        $this->methodBindings[$this->parseBindMethod($method)] = $callback;
    }

    /**
     * Get the method to be bound in class@method format.
     */
    protected function parseBindMethod(array|string $method): string
    {
        if (\is_array($method)) {
            return $method[0] . '@' . $method[1];
        }

        return $method;
    }

    /**
     * Get the method binding for the given method.
     *
     * @param string $method
     * @param mixed $instance
     * @return mixed
     */
    public function callMethodBinding($method, $instance)
    {
        return $this->methodBindings[$method]($instance, $this);
    }

    /**
     * Register a binding if it hasn't already been registered.
     */
    public function bindIf(string $abstract, array|string|null $concrete = null, bool $shared = false): void
    {
        if (!$this->bound($abstract)) {
            $this->bind($abstract, $concrete, $shared);
        }
    }

    /**
     * Register a shared binding in the container.
     */
    public function singleton(string $abstract, array|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Register a shared binding if it hasn't already been registered.
     */
    public function singletonIf(string $abstract, array|string|null $concrete = null): void
    {
        if (!$this->bound($abstract)) {
            $this->singleton($abstract, $concrete);
        }
    }

    /**
     * Register a scoped binding in the container.
     */
    public function scoped(string $abstract, array|string|null $concrete = null): void
    {
        $this->scopedInstances[] = $abstract;

        $this->singleton($abstract, $concrete);
    }

    /**
     * Register a scoped binding if it hasn't already been registered.
     */
    public function scopedIf(string $abstract, array|string|null $concrete = null): void
    {
        if (!$this->bound($abstract)) {
            $this->scoped($abstract, $concrete);
        }
    }

    /**
     * "Extend" an abstract type in the container.
     *
     * @throws \InvalidArgumentException
     */
    public function extend(string $abstract, array $closure): void
    {
        $abstract = $this->getAlias($abstract);

        if (isset($this->instances[$abstract])) {
            $this->instances[$abstract] = $closure($this->instances[$abstract], $this);

            $this->rebound($abstract);
        } else {
            $this->extenders[$abstract][] = $closure;

            if ($this->resolved($abstract)) {
                $this->rebound($abstract);
            }
        }
    }

    /**
     * Register an existing instance as shared in the container.
     *
     * @param string $abstract
     * @param mixed $instance
     * @return mixed
     */
    public function instance($abstract, $instance)
    {
        if (isset($this->aliases[$abstract])) {
            throw new \LogicException('Cannot bind instance to alias \'' . $abstract .
                '\'. Bind instance directly to root target [' . $this->getAlias($abstract) . '].');
        }

        $isBound = $this->inBindingsOrInstances($abstract);

        // We'll check to determine if this type has been bound before, and if it has
        // we will fire the rebound callbacks registered with the container and it
        // can be updated with consuming classes that have gotten resolved here.
        $this->instances[$abstract] = $instance;

        if ($isBound) {
            $this->rebound($abstract);
        }

        return $instance;
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    public function isInInstances(string $abstract, mixed $instance, bool $resolve = true): bool
    {
        return $instance === ($this->instances[$abstract] ?? ($resolve ? $this->make($abstract) : null));
    }

    /**
     * Remove an alias from the contextual binding alias cache.
     */
    protected function removeAbstractAlias(string $searched): bool
    {
        if (!isset($this->aliases[$searched])) {
            return false;
        }

        $this->alreadyRetrievedAliases = [];

        if (\count($this->abstractAliases[$this->aliases[$searched]]) === 1) {
            unset($this->abstractAliases[$this->aliases[$searched]]);
            unset($this->aliases[$searched]);

            return true;
        }

        $this->abstractAliases[$this->aliases[$searched]] =
            \array_diff($this->abstractAliases[$this->aliases[$searched]], [$searched]);
        unset($this->aliases[$searched]);

        return true;
    }

    /**
     * Assign a set of tags to a given binding.
     *
     * @param array|string $abstracts
     * @param array|mixed ...$tags
     * @return void
     */
    public function tag($abstracts, $tags)
    {
        $tags = is_array($tags) ? $tags : array_slice(func_get_args(), 1);

        foreach ($tags as $tag) {
            if (!isset($this->tags[$tag])) {
                $this->tags[$tag] = [];
            }

            foreach ((array)$abstracts as $abstract) {
                $this->tags[$tag][] = $abstract;
            }
        }
    }

    /**
     * Resolve all the bindings for a given tag.
     *
     * @param string $tag
     * @return iterable
     */
    public function tagged($tag)
    {
        if (!isset($this->tags[$tag])) {
            return [];
        }

        return new RewindableGenerator(function () use ($tag) {
            foreach ($this->tags[$tag] as $abstract) {
                yield $this->make($abstract);
            }
        }, count($this->tags[$tag]));
    }

    /**
     * Alias a type to a different name.
     *
     * @param string $abstract
     * @param string $alias
     * @return void
     *
     * @throws \LogicException
     */
    public function alias($abstract, $alias)
    {
        if ($this->inBindingsOrInstances($alias)) {
            throw new \LogicException('Cannot map alias \'' . $alias .
                '\' because it is already registered as a root binding or instance.');
        }

        $rootAbstractTarget = $this->getAlias($abstract);

        if ($rootAbstractTarget === $alias) {
            throw new \LogicException('\'' . $alias . '\' cannot be aliased to its resolved target.');
        }

        $this->removeAbstractAlias($alias);

        $this->aliases[$alias] = $rootAbstractTarget;

        $this->abstractAliases[$rootAbstractTarget][] = $alias;
    }

    /**
     * Bind a new callback to an abstract's rebind event.
     */
    public function rebinding(string $abstract, array $callback): mixed
    {
        $this->reboundCallbacks[$abstract = $this->getAlias($abstract)][] = $callback;

        if ($this->bound($abstract)) {
            return $this->make($abstract);
        }

        return null;
    }

    /**
     * Refresh an instance on the given target and method.
     */
    public function refresh(string $abstract, \WeakReference $target, string $method): mixed
    {
        return $this->rebinding($abstract, [static function ($app, $instance) use ($target, $method) {
            $target->get()?->{$method}($instance);
        }, '__invoke']);
    }

    /**
     * Fire the "rebound" callbacks for the given abstract type.
     *
     * @param string $abstract
     * @return void
     */
    protected function rebound(string $abstract): void
    {
        $instance = $this->make($abstract);

        foreach ($this->getReboundCallbacks($abstract) as $callback) {
            $callback($this, $instance);
        }
    }

    /**
     * Get the rebound callbacks for a given type.
     */
    protected function getReboundCallbacks(string $abstract): array
    {
        return $this->reboundCallbacks[$abstract] ?? [];
    }

    /**
     * Call the given callable / class@method and inject its dependencies.
     *
     * @param callable|string $callback
     * @param array<string, mixed> $parameters
     * @param string|null $defaultMethod
     * @return mixed
     *
     * @throws \InvalidArgumentException
     */
    public function call($callback, array $parameters = [], ?string $defaultMethod = null)
    {
        return BoundMethod::call($this, $callback, $parameters, $defaultMethod);
    }

    /**
     * An alias function name for make().
     *
     * @param string|callable $abstract
     * @param array $parameters
     * @return mixed
     *
     * @throws \MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException
     */
    public function makeWith($abstract, array $parameters = [])
    {
        return $this->make($abstract, $parameters);
    }

    /**
     * Resolve the given array-callable or string (not \Closure) from the container.
     *
     * @param string|callable|array $abstract
     * @param array $parameters
     * @return mixed
     *
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    public function make($abstract, array $parameters = [])
    {
        return $this->resolve($abstract, $parameters);
    }

    /**
     * Resolve the string from the container.
     *
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    public function makeWithoutAlias(string $abstract, array $parameters = []): mixed
    {
        return $this->resolveWithoutAlias($abstract, $parameters);
    }

    /**
     * {@inheritdoc}
     *
     * @return mixed
     */
    public function get(string $id)
    {
        try {
            return $this->resolveString($id);
        } catch (Exception $e) {
            if ($this->has($id) || $e instanceof CircularDependencyException) {
                throw $e;
            }

            throw new EntryNotFoundException($id, is_int($e->getCode()) ? $e->getCode() : 0, $e);
        }
    }

    /**
     * Resolve the given array-callable or string (not \Closure) from the container.
     *
     * @param string|callable|array $abstract
     * @param array $parameters
     * @param bool $raiseEvents
     * @return mixed
     *
     * @throws \MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException
     * @throws \MacropaySolutions\Kernel\Contracts\Container\CircularDependencyException
     * @throws ReflectionException
     */
    protected function resolve($abstract, $parameters = [], $raiseEvents = true)
    {
        if (\is_string($abstract)) {
            return $this->resolveString($abstract, $parameters, $raiseEvents);
        }

        return $this->resolveArrayCallable($abstract, $parameters, $raiseEvents);
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    protected function resolveArrayCallable(array $abstract, array $parameters, bool $raiseEvents = true): mixed
    {
        $object = $abstract($this, $parameters);

        // typed callbacks match string ids only, so an array callable fires just the global ones
        if ($raiseEvents) {
            $this->fireCallbackArray($object, $this->globalResolvingCallbacks);
            $this->fireCallbackArray($object, $this->globalAfterResolvingCallbacks);
        }

        return $object;
    }

    /**
     * Resolve the given final string from the container without alias.
     *
     * @throws \MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException
     * @throws \MacropaySolutions\Kernel\Contracts\Container\CircularDependencyException
     * @throws ReflectionException
     */
    protected function resolveWithoutAlias(string $abstract, array $parameters = [], $raiseEvents = true): mixed
    {
        if ($abstract === '') {
            throw new BindingResolutionException('Can\'t resolve empty string');
        }

        return $this->resolveFinalString($abstract, $parameters, $raiseEvents);
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    protected function resolveString(string $abstract, array $parameters = [], bool $raiseEvents = true): mixed
    {
        if ($abstract === '') {
            throw new BindingResolutionException('Can\'t resolve empty string');
        }

        return $this->resolveFinalString($this->getAlias($abstract), $parameters, $raiseEvents);
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    protected function resolveFinalString(string $abstract, array $parameters, bool $raiseEvents = true): mixed
    {
        // If an instance of the type is currently being managed as a singleton we'll
        // just return an existing instance instead of instantiating new instances
        // so the developer can keep using the same objects instance every time.
        if (isset($this->instances[$abstract]) && [] === $parameters) {
            return $this->instances[$abstract];
        }

        // First we'll fire any event handlers which handle the "before" resolving of
        // specific types. This gives some hooks the chance to add various extends
        // calls to change the resolution of objects that they're interested in.
        if ($raiseEvents) {
            $this->fireBeforeResolvingCallbacks($abstract, $parameters);
        }

        $concrete = $this->getConcrete($abstract);

        // We're ready to instantiate an instance of the concrete type registered for
        // the binding. This will instantiate the types, as well as resolve any of
        // its "nested" dependencies recursively until all have gotten resolved.
        $object = $this->handleObjectInstantiationLogic($concrete, $parameters, $abstract);

        // If we defined any extenders for this type, we'll need to spin through them
        // and apply them to the object being built. This allows for the extension
        // of services, such as changing configuration or decorating the object.
        if (isset($this->extenders[$abstract])) {
            foreach ($this->extenders[$abstract] as $extender) {
                $object = $extender($object, $this);
            }
        }

        // If the requested type is registered as a singleton we'll want to cache off
        // the instances in "memory" so we can return it later without creating an
        // entirely new instance of an object on each subsequent request for it.
        if ($this->isBoundAsShared($abstract) && [] === $parameters) {
            $this->instances[$abstract] = $object;
        }

        if ($raiseEvents) {
            $this->fireResolvingCallbacks($abstract, $object);
        }

        // Before returning, we will also set the resolved flag to "true" and pop off
        // the parameter overrides for this build. After those two things are done
        // we will be ready to return back the fully constructed class instance.
        $this->resolved[$abstract] = true;

        return $object;
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    protected function handleObjectInstantiationLogic(mixed $concrete, array $parameters, string $abstract): mixed
    {
        if (static::$circularDependencyMemoryLimit > 0) {
            return $this->getObject($concrete, $this->isBuildable($concrete, $abstract), $abstract, $parameters);
        }

        if (!$this->isBuildable($concrete, $abstract)) {
            return $this->make($concrete, $parameters);
        }

        return $this->build($concrete, $parameters);
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    protected function getObject(
        mixed $concrete,
        bool $isBuildable,
        string $initialAbstract,
        array $parameters = []
    ): mixed {
        if (($this->monitorResolvingAbstractMap[$initialAbstract]['i'] ??= 0) < 7) {
            return $this->returnObject($concrete, $isBuildable, $initialAbstract, $parameters);
        }

        if (!isset($this->monitorResolvingAbstractMap[$initialAbstract]['b'])) {
            $this->monitorResolvingAbstractMap[$initialAbstract]['b'] = \memory_get_usage(true);

            return $this->returnObject($concrete, $isBuildable, $initialAbstract, $parameters);
        }

        if (
            static::$circularDependencyMemoryLimit >
                (\memory_get_usage(true) - $this->monitorResolvingAbstractMap[$initialAbstract]['b'])
        ) {
            return $this->returnObject($concrete, $isBuildable, $initialAbstract, $parameters);
        }

        throw new CircularDependencyException(
            'Circular dependency detected while resolving [' . $initialAbstract .
                ']. Memory limit difference reached or exceeded ' . static::$circularDependencyMemoryLimit .
                ' bytes: ' . \json_encode($this->monitorResolvingAbstractMap)
        );
    }

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     * @throws ReflectionException
     */
    protected function returnObject(
        mixed $concrete,
        bool $isBuildable,
        string $initialAbstract,
        array $parameters = []
    ): mixed {
        try {
            $this->monitorResolvingAbstractMap[$initialAbstract]['i']++;

            return $isBuildable ? $this->build($concrete, $parameters) : $this->make($concrete, $parameters);
        } finally {
            if (0 === --$this->monitorResolvingAbstractMap[$initialAbstract]['i']) {
                unset($this->monitorResolvingAbstractMap[$initialAbstract]);
            }
        }
    }

    /**
     * Get the concrete type for a given abstract.
     *
     * @param string $abstract
     * @return mixed
     */
    protected function getConcrete($abstract)
    {
        // If we don't have a registered resolver or concrete for the type, we'll just
        // assume each type is a concrete name and will attempt to resolve it as is
        // since the container should be able to resolve concretes automatically.
        if (isset($this->bindings[$abstract])) {
            return $this->bindings[$abstract]['concrete'];
        }

        return $abstract;
    }

    /**
     * Determine if the given concrete is buildable.
     *
     * @param mixed $concrete
     * @param string $abstract
     * @return bool
     */
    protected function isBuildable(array|string $concrete, string $abstract): bool
    {
        return $concrete === $abstract || \is_array($concrete);
    }

    /**
     * Instantiate a concrete instance of the given type.
     *
     * @throws \MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException
     * @throws \MacropaySolutions\Kernel\Contracts\Container\CircularDependencyException
     * @throws ReflectionException
     */
    public function build(array|string $concrete, array $parameters = []): mixed
    {
        if (\is_array($concrete)) {
            return $concrete($this, $parameters);
        }

        try {
            if ($parameters !== [] && \array_is_list($parameters)) {
                return new $concrete(...$parameters);
            }

            if (
                [] === BoundMethod::getAndCachePrecompiledAutoWiringClassMethodParametersMapForClassAndMethod(
                    \ltrim($concrete, '\\'),
                    '__construct'
                )
            ) {
                return new $concrete();
            }

            return new $concrete(...\array_values(BoundMethod::getConstructDependencies(
                $this,
                $concrete,
                $parameters
            )));
        } catch (\Error $e) {
            throw $this->bindingResolutionExceptionFor($concrete, $e) ?? $e;
        }
    }

    /**
     * Turn PHP's "not found" / "cannot instantiate" errors for the class being built into a resolution exception.
     * Errors thrown from inside its constructor or for another class are left alone.
     */
    private function bindingResolutionExceptionFor(string $concrete, \Error $e): ?BindingResolutionException
    {
        $class = \ltrim($concrete, '\\');

        return match ($e->getMessage()) {
            'Class "' . $class . '" not found' =>
                new BindingResolutionException('Target class [' . $concrete . '] does not exist.', 0, $e),
            'Cannot instantiate interface ' . $class =>
                new BindingResolutionException('Target interface [' . $concrete . '] is not instantiable.', 0, $e),
            'Cannot instantiate trait ' . $class =>
                new BindingResolutionException('Target trait [' . $concrete . '] is not instantiable.', 0, $e),
            'Cannot instantiate abstract class ' . $class, 'Cannot instantiate enum ' . $class =>
                new BindingResolutionException('Target class [' . $concrete . '] is not instantiable.', 0, $e),
            default => null,
        };
    }

    /**
     * Register a new before resolving callback for all types.
     */
    public function beforeResolving(array|string $abstract, callable|null $callback = null): void
    {
        if (!\is_string($abstract)) {
            if (null === $callback) {
                $this->globalBeforeResolvingCallbacks[] = $abstract;
            }

            return;
        }

        if (null === $callback) {
            return;
        }

        $abstract = $this->getAlias($abstract);

        if ($this->isTypeAbstract($abstract)) {
            $this->beforeResolvingCallbacks[$abstract][] = $callback;

            return;
        }

        $this->beforeResolvingAliasWordCallables[$abstract][] = $callback;
    }

    /**
     * Register a new resolving callback.
     *
     * Note that the execution speed decreases with the increase of resolvingCallbacks !!!
     */
    public function resolving(array|string $abstract, callable|null $callback = null): void
    {
        if (!\is_string($abstract)) {
            if (null === $callback) {
                $this->globalResolvingCallbacks[] = $abstract;
            }

            return;
        }

        if (null === $callback) {
            return;
        }

        $abstract = $this->getAlias($abstract);

        if ($this->isTypeAbstract($abstract)) {
            $this->resolvingCallbacks[$abstract][] = $callback;

            return;
        }

        $this->resolvingAliasWordCallables[$abstract][] = $callback;
    }

    /**
     * Register a new after resolving callback for all types.
     *
     * Note that the execution speed decreases with the increase of resolvingCallbacks !!!
     */
    public function afterResolving(array|string $abstract, callable|null $callback = null): void
    {
        if (!\is_string($abstract)) {
            if (null === $callback) {
                $this->globalAfterResolvingCallbacks[] = $abstract;
            }

            return;
        }

        if (null === $callback) {
            return;
        }

        $abstract = $this->getAlias($abstract);

        if ($this->isTypeAbstract($abstract)) {
            $this->afterResolvingCallbacks[$abstract][] = $callback;

            return;
        }

        $this->afterResolvingAliasWordCallables[$abstract][] = $callback;
    }

    /**
     * A type matches subclasses and implementations in a loop, an alias word only by key
     */
    protected function isTypeAbstract(string $abstract): bool
    {
        // a namespaced name is a type and needs no autoload; a dotted one is never a class
        if (\str_contains($abstract, '\\')) {
            return true;
        }

        return !\str_contains($abstract, '.') && (\class_exists($abstract) || \interface_exists($abstract, false));
    }

    /**
     * Fire all the before resolving callbacks.
     *
     * @param string $abstract
     * @param array $parameters
     * @return void
     */
    protected function fireBeforeResolvingCallbacks($abstract, $parameters = [])
    {
        // before callbacks work on the id as a class or binding name, so they need a string
        if (\is_string($abstract)) {
            $this->fireBeforeResolvingCallbacksForString($abstract, $parameters);
        }
    }

    /**
     * Fire all the before resolving callbacks for a string id.
     */
    protected function fireBeforeResolvingCallbacksForString(string $abstract, array $parameters = []): void
    {
        if ([] !== $this->globalBeforeResolvingCallbacks) {
            $this->fireBeforeCallbackArray($abstract, $parameters, $this->globalBeforeResolvingCallbacks);
        }

        if (
            [] !== $this->beforeResolvingCallbacks
            && [] !== ($callbacks = $this->getBeforeResolvingCallbacksForString($abstract))
        ) {
            $this->fireBeforeCallbackArray(
                $abstract,
                $parameters,
                $callbacks
            );
        }

        if (
            [] !== $this->beforeResolvingAliasWordCallables
            && isset($this->beforeResolvingAliasWordCallables[$abstract])
        ) {
            $this->fireBeforeCallbackArray($abstract, $parameters, $this->beforeResolvingAliasWordCallables[$abstract]);
        }
    }

    /**
     * Fire an array of callbacks with an object.
     *
     * @param string $abstract
     * @param array $parameters
     * @param array $callbacks
     * @return void
     */
    protected function fireBeforeCallbackArray($abstract, $parameters, array $callbacks)
    {
        foreach ($callbacks as $callback) {
            $callback($abstract, $parameters, $this);
        }
    }

    /**
     * Fire all the resolving callbacks.
     * This is override in \App\Application for FormRequest and other instanceof type check
     *
     * @param string|array $abstract
     * @param mixed $object
     * @return void
     */
    protected function fireResolvingCallbacks($abstract, $object)
    {
        if (\is_string($abstract)) {
            $this->fireResolvingCallbacksForString($abstract, $object);

            return;
        }

        // typed callbacks match string ids only
        $this->fireCallbackArray($object, $this->globalResolvingCallbacks);
        $this->fireCallbackArray($object, $this->globalAfterResolvingCallbacks);
    }

    /**
     * Fire all the resolving callbacks for a string id.
     */
    protected function fireResolvingCallbacksForString(string $abstract, mixed $object): void
    {
        if ([] !== $this->globalResolvingCallbacks) {
            $this->fireCallbackArray($object, $this->globalResolvingCallbacks);
        }

        // no call while no type is registered, the usual case
        if (
            [] !== $this->resolvingCallbacks
            && [] !== ($callbacks = $this->getResolvingCallbacksForString($abstract, $object))
        ) {
            $this->fireCallbackArray($object, $callbacks);
        }

        if (
            [] !== $this->resolvingAliasWordCallables
            && isset($this->resolvingAliasWordCallables[$abstract])
        ) {
            $this->fireCallbackArray($object, $this->resolvingAliasWordCallables[$abstract]);
        }

        $this->fireAfterResolvingCallbacksForString($abstract, $object);
    }

    /**
     * Fire all the after resolving callbacks.
     * This is called in \App\Application for FormRequest and other instanceof type check
     * @param string|array $abstract
     * @param mixed $object
     * @return void
     */
    protected function fireAfterResolvingCallbacks($abstract, $object)
    {
        if (\is_string($abstract)) {
            $this->fireAfterResolvingCallbacksForString($abstract, $object);

            return;
        }

        // typed callbacks match string ids only
        $this->fireCallbackArray($object, $this->globalAfterResolvingCallbacks);
    }

    /**
     * Fire all the after resolving callbacks for a string id.
     */
    protected function fireAfterResolvingCallbacksForString(string $abstract, mixed $object): void
    {
        if ([] !== $this->globalAfterResolvingCallbacks) {
            $this->fireCallbackArray($object, $this->globalAfterResolvingCallbacks);
        }

        // no call while no type is registered, the usual case
        if (
            [] !== $this->afterResolvingCallbacks
            && [] !== ($callables = $this->getAfterResolvingCallbacksForString($abstract, $object))
        ) {
            $this->fireCallbackArray($object, $callables);
        }

        if (
            [] !== $this->afterResolvingAliasWordCallables
            && isset($this->afterResolvingAliasWordCallables[$abstract])
        ) {
            $this->fireCallbackArray($object, $this->afterResolvingAliasWordCallables[$abstract]);
        }
    }

    /**
     * Get all before resolving callbacks for a given type.
     */
    protected function getBeforeResolvingCallbacksForType(mixed $abstract): array
    {
        if (!\is_string($abstract)) {
            return [];
        }

        // with the binding name ones: overrides written before those had their own map fire them only through here
        return \array_merge(
            $this->getBeforeResolvingCallbacksForString($abstract),
            $this->beforeResolvingAliasWordCallables[$abstract] ?? []
        );
    }

    /**
     * Get all before resolving callbacks for a string id.
     */
    protected function getBeforeResolvingCallbacksForString(string $abstract): array
    {
        if ([] === $this->beforeResolvingCallbacks) {
            return [];
        }

        if (
            isset(
                static::getCachedFileContentsFromMemory(static::RESOLVING_EVENTS_PHP)['beforeResolving'][$abstract]
            )
        ) {
            if ([] === static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['beforeResolving'][$abstract]) {
                return [];
            }

            $groups = \array_intersect_key(
                $this->beforeResolvingCallbacks,
                static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['beforeResolving'][$abstract]
            );

            return $groups !== [] ? \array_merge(...\array_values($groups)) : [];
        }

        static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['beforeResolving'][$abstract] = [];

        foreach ($this->beforeResolvingCallbacks as $type => $callbacks) {
            if ($type === $abstract || \is_subclass_of($abstract, $type)) {
                static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['beforeResolving'][$abstract][$type] = 0;
            }
        }

        return $this->getBeforeResolvingCallbacksForString($abstract);
    }

    /**
     * Get all resolving callbacks for a given type.
     * This is override in \App\Application for FormRequest and other instanceof type check
     */
    protected function getResolvingCallbacksForType(mixed $abstract, mixed $object): array
    {
        if (!\is_string($abstract)) {
            return [];
        }

        // with the binding name ones: overrides written before those had their own map fire them only through here
        return \array_merge(
            $this->getResolvingCallbacksForString($abstract, $object),
            $this->resolvingAliasWordCallables[$abstract] ?? []
        );
    }

    /**
     * Get all resolving callbacks for a string id.
     */
    protected function getResolvingCallbacksForString(string $abstract, mixed $object): array
    {
        if ([] === $this->resolvingCallbacks) {
            return [];
        }

        $cacheKey = $abstract . '___' . (\is_object($object) ? $object::class : \gettype($object));

        if (
            isset(
                static::getCachedFileContentsFromMemory(static::RESOLVING_EVENTS_PHP)['resolving'][$cacheKey]
            )
        ) {
            if ([] === static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['resolving'][$cacheKey]) {
                return [];
            }

            $groups = \array_intersect_key(
                $this->resolvingCallbacks,
                static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['resolving'][$cacheKey]
            );

            return $groups !== [] ? \array_merge(...\array_values($groups)) : [];
        }

        static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['resolving'][$cacheKey] = [];

        foreach ($this->resolvingCallbacks as $type => $callbacks) {
            if ($type === $abstract || $object instanceof $type) {
                static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['resolving'][$cacheKey][$type] = 0;
            }
        }

        return $this->getResolvingCallbacksForString($abstract, $object);
    }

    /**
     * Get all after resolving callbacks for a given type.
     */
    protected function getAfterResolvingCallbacksForType(mixed $abstract, mixed $object): array
    {
        if (!\is_string($abstract)) {
            return [];
        }

        // with the binding name ones: overrides written before those had their own map fire them only through here
        return \array_merge(
            $this->getAfterResolvingCallbacksForString($abstract, $object),
            $this->afterResolvingAliasWordCallables[$abstract] ?? []
        );
    }

    /**
     * Get all after resolving callbacks for a string id.
     */
    protected function getAfterResolvingCallbacksForString(string $abstract, mixed $object): array
    {
        if ([] === $this->afterResolvingCallbacks) {
            return [];
        }

        $cacheKey = $abstract . '___' . (\is_object($object) ? $object::class : \gettype($object));

        if (
            isset(
                static::getCachedFileContentsFromMemory(static::RESOLVING_EVENTS_PHP)['afterResolving'][$cacheKey]
            )
        ) {
            if ([] === static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['afterResolving'][$cacheKey]) {
                return [];
            }

            $groups = \array_intersect_key(
                $this->afterResolvingCallbacks,
                static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['afterResolving'][$cacheKey]
            );

            return $groups !== [] ? \array_merge(...\array_values($groups)) : [];
        }

        static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['afterResolving'][$cacheKey] = [];

        foreach ($this->afterResolvingCallbacks as $type => $callbacks) {
            if ($type === $abstract || $object instanceof $type) {
                static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]['afterResolving'][$cacheKey][$type] = 0;
            }
        }

        return $this->getAfterResolvingCallbacksForString($abstract, $object);
    }

    /**
     * Fire an array of callbacks with an object.
     *
     * @param mixed $object
     * @param array $callbacks
     * @return void
     */
    protected function fireCallbackArray($object, array $callbacks)
    {
        foreach ($callbacks as $callback) {
            $callback($object, $this);
        }
    }

    /**
     * Get the container's bindings.
     *
     * @return array
     */
    public function getBindings()
    {
        return $this->bindings;
    }

    /**
     * Get the alias for an abstract if available.
     *
     * @param string $abstract
     * @return string
     */
    public function getAlias($abstract)
    {
        if (!\is_string($abstract) || !isset($this->aliases[$abstract])) {
            return $abstract;
        }

        if (isset($this->alreadyRetrievedAliases[$abstract])) {
            return $this->alreadyRetrievedAliases[$abstract];
        }

        $k = $abstract;
        $i = 0;

        do {
            $abstract = $this->aliases[$abstract];

            if (++$i > 100) {
                throw new \RuntimeException('Circular alias detected for ' . $k);
            }
        } while (isset($this->aliases[$abstract]));

        return $this->alreadyRetrievedAliases[$k] = $abstract;
    }

    /**
     * Get the extender callbacks for a given type.
     *
     * @param string $abstract
     * @return array
     */
    protected function getExtenders($abstract)
    {
        return $this->extenders[$this->getAlias($abstract)] ?? [];
    }

    /**
     * Remove all the extender callbacks for a given type.
     *
     * @param string $abstract
     * @return void
     */
    public function forgetExtenders($abstract)
    {
        unset($this->extenders[$this->getAlias($abstract)]);
    }

    /**
     * Drop all the stale instances and aliases.
     *
     * @param string $abstract
     * @return void
     */
    protected function dropStaleInstances($abstract)
    {
        unset($this->instances[$abstract]);
    }

    /**
     * Remove a resolved instance from the instance cache.
     *
     * @param string $abstract
     * @return void
     */
    public function forgetInstance($abstract)
    {
        unset($this->instances[$abstract]);
    }

    /**
     * Clear all the instances from the container.
     *
     * @return void
     */
    public function forgetInstances()
    {
        $this->instances = [];
    }

    /**
     * Clear all the scoped instances from the container.
     *
     * @return void
     */
    public function forgetScopedInstances()
    {
        foreach ($this->scopedInstances as $scoped) {
            unset($this->instances[$scoped]);
        }
    }

    /**
     * Flush the container of all bindings and resolved instances.
     *
     * @return void
     */
    public function flush()
    {
        $this->aliases = [];
        $this->alreadyRetrievedAliases = [];
        $this->resolved = [];
        $this->bindings = [];
        $this->instances = [];
        $this->abstractAliases = [];
        $this->scopedInstances = [];
    }

    /**
     * Get the globally available instance of the container.
     */
    public static function getInstance(): static
    {
        return static::$instance ??= new static();
    }

    /**
     * Set the shared instance of the container.
     */
    public static function setInstance(?ContainerContract $container = null): null|static|ContainerContract
    {
        return static::$instance = $container;
    }

    public static function setBootstrapCacheFiles(string $cacheDir): void
    {
        static::$bootstrapCachedFiles = static::getBootstrapCachedFiles($cacheDir);
    }

    protected static function getBootstrapCachedFiles(string $cacheDir): ?array
    {
        if (\file_exists($cacheDir . DIRECTORY_SEPARATOR . static::MERGED_CACHED_FILES_PHP)) {
            return require $cacheDir . DIRECTORY_SEPARATOR . static::MERGED_CACHED_FILES_PHP;
        }

        return \is_dir($cacheDir) ?
            (\is_array($cacheDir = \scandir($cacheDir)) ? \array_flip($cacheDir) : null) :
            null;
    }

    /**
     * Determine if a given offset exists.
     *
     * @param string $offset
     * @return bool
     */
    public function offsetExists($offset): bool
    {
        return $this->bound($offset);
    }

    /**
     * Get the value at a given offset.
     *
     * @param string $offset
     * @return mixed
     */
    public function offsetGet($offset): mixed
    {
        return $this->make($offset);
    }

    /**
     * Set the value at a given offset.
     *
     * @param string $offset
     * @param mixed $value
     * @return void
     */
    public function offsetSet($offset, $value): void
    {
        if (!\is_array($value) && !\is_string($value) && null !== $value) {
            $this->instance($offset, $value);

            return;
        }

        $this->bind($offset, $value);
    }

    /**
     * Unset the value at a given offset.
     *
     * @param string $offset
     * @return void
     */
    public function offsetUnset($offset): void
    {
        unset($this->bindings[$offset], $this->instances[$offset], $this->resolved[$offset]);
    }

    /**
     * Dynamically access container services.
     *
     * @param string $key
     * @return mixed
     */
    public function __get($key)
    {
        return $this[$key];
    }

    /**
     * Dynamically set container services.
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function __set($key, $value)
    {
        $this[$key] = $value;
    }

    /**
     * Get the path to the bootstrap directory.
     *
     * @param string $path
     * @return string
     */
    public function bootstrapPath($path = '')
    {
        throw new \Exception(__FUNCTION__ . ' not implemented');
    }

    /**
     * Get the path to the cached services.php file.
     *
     * @return string
     */
    public function getCachedServicesPath()
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::SERVICES_PHP);
    }

    /**
     * Determine if the application configuration is cached.
     *
     * @return bool
     */
    public function configurationIsCached()
    {
        return isset(static::$bootstrapCachedFiles[static::CONFIG_PHP]);
    }

    /**
     * Get the path to the configuration cache file.
     *
     * @return string
     */
    public function getCachedConfigPath()
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::CONFIG_PHP);
    }

    /**
     * Determine if the application routes are cached.
     *
     * @return bool
     */
    public function routesAreCached()
    {
        return isset(static::$bootstrapCachedFiles[static::ROUTES_PHP]);
    }

    /**
     * Get the path to the routes cache file.
     *
     * @return string
     */
    public function getCachedRoutesPath()
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::ROUTES_PHP);
    }

    /**
     * Get the path to the fast routes cache file.
     */
    public function getCachedFastRoutesPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::FAST_ROUTES_PHP);
    }

    public function autowiringIsCached(): bool
    {
        return isset(static::$bootstrapCachedFiles[static::AUTOWIRING_PHP]);
    }

    public function abstractToTypeOfResolvingCallbacksEventsAsKeysIsCached(): bool
    {
        return isset(static::$bootstrapCachedFiles[static::RESOLVING_EVENTS_PHP]);
    }

    public function getCachedAutowiringPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::AUTOWIRING_PHP);
    }

    public function getMergedCachedFilesPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::MERGED_CACHED_FILES_PHP);
    }

    public function getCachedAbstractToTypeOfResolvingCallbacksEventsAsKeysPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::RESOLVING_EVENTS_PHP);
    }

    /**
     * Determine if the application events are cached.
     *
     * @return bool
     */
    public function eventsAreCached()
    {
        return isset(static::$bootstrapCachedFiles[static::EVENTS_PHP]);
    }

    /**
     * Determine if the application events as observers are cached.
     */
    public function eventsAsObserversAreCached(): bool
    {
        return isset(static::$bootstrapCachedFiles[static::OBSERVERS_PHP]);
    }

    public static function issetBootstrapCacheFileKey(string $fileName): bool
    {
        return isset(static::$bootstrapCachedFiles[$fileName]);
    }

    /**
     * Determine if the application commands are cached.
     */
    public function commandsAreCached(): bool
    {
        return isset(static::$bootstrapCachedFiles[static::COMMANDS_PHP]);
    }

    /**
     * Get the path to the events cache file.
     *
     * @return string
     */
    public function getCachedEventsPath()
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::EVENTS_PHP);
    }

    /**
     * Get the path to the events as observers cache file.
     */
    public function getCachedEventsAsObserversPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::OBSERVERS_PHP);
    }

    /**
     * Get the path to the commands cache file.
     */
    public function getCachedCommandsPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::COMMANDS_PHP);
    }

    /**
     * Get the path to the cache file of the lazy console bindings.
     */
    public function getCachedCommandsBindingsPath(): string
    {
        return $this->bootstrapPath('cache' . DIRECTORY_SEPARATOR . static::COMMANDS_BINDINGS_PHP);
    }

    public static function getCachedFileContentsFromMemory(string $fileName): ?array
    {
        if (\is_array(static::$bootstrapCachedFiles[$fileName] ?? null)) {
            return static::$bootstrapCachedFiles[$fileName];
        }

        $app = static::getInstance();

        if ($fileName === static::AUTOWIRING_PHP && $app->autowiringIsCached()) {
            return static::$bootstrapCachedFiles[$fileName] = require $app->getCachedAutowiringPath();
        }

        if (
            $fileName === static::RESOLVING_EVENTS_PHP
            && $app->abstractToTypeOfResolvingCallbacksEventsAsKeysIsCached()
        ) {
            return static::$bootstrapCachedFiles[$fileName] =
                require $app->getCachedAbstractToTypeOfResolvingCallbacksEventsAsKeysPath();
        }

        return null;
    }
}
