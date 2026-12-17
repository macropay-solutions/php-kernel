<?php

namespace MacropaySolutions\Kernel\Container;

use Closure;
use InvalidArgumentException;
use MacropaySolutions\Kernel\Console\DiscoverAutowiring;
use MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException;
use ReflectionFunction;
use ReflectionMethod;

class BoundMethod
{
    public const MACROPAY_SOLUTIONS_FRAMEWORK_AUTOWIRING_NS = '\\MacropaySolutions\\Framework\\Autowiring\\';

    /**
     * [
     *   '{classFqn}' => [
     *     '{methodName}' => [
     *       '{paramName1}' => [
     *         'c' => string, // can not exist
     *         'v' => bool, // can not exist
     *         'o' => bool, // can not exist
     *         'd' => mixed, // can not exist
     *       ],
     *       '{paramName2}' => [
     *         'c' => string, // can not exist
     *         'v' => bool, // can not exist
     *         'o' => bool, // can not exist
     *         'd' => mixed, // can not exist
     *       ],
     *     ]
     *   ]
     * ]
     * If the method has variadic or with default value
     */
    protected static ?array $precompiledAutoWiringClassMethodParametersMap = null;

    public static function getPrecompiledAutoWiringClassMethodParametersMap(): ?array
    {
        return static::$precompiledAutoWiringClassMethodParametersMap;
    }

    /**
     * @throws \ReflectionException
     */
    public static function getAndCachePrecompiledAutoWiringClassMethodParametersMapForClassAndMethod(
        string $class,
        string $method
    ): array {
        return static::$precompiledAutoWiringClassMethodParametersMap[$class][$method] ??= (
            static function (string $class, string $method): array {
                $cacheClass = self::MACROPAY_SOLUTIONS_FRAMEWORK_AUTOWIRING_NS . self::getHashedAutowireClass($class);

                if (\class_exists($cacheClass)) {
                    static::$precompiledAutoWiringClassMethodParametersMap[$class] = $cacheClass::MAP ?? [];

                    if (isset(static::$precompiledAutoWiringClassMethodParametersMap[$class][$method])) {
                        return static::$precompiledAutoWiringClassMethodParametersMap[$class][$method];
                    }
                }

                if (
                    !\class_exists($class)
                    || !\in_array(\strtolower($method), \array_map(\strtolower(...), \get_class_methods($class)), true)
                ) {
                    return [];
                }

                $parameters = [];

                foreach ((new \ReflectionMethod($class, $method))->getParameters() as $p) {
                    $parameters[$p->getName()] = DiscoverAutowiring::getParameterDetails($p);
                }

                return $parameters;
            }
        )($class, $method);
    }

    /**
     * Call the given Closure / class@method and inject its dependencies.
     *
     * @param Container $container
     * @param callable|array|string $callback
     * @param array $parameters
     * @param string|null $defaultMethod
     * @return mixed
     *
     * @throws \ReflectionException
     * @throws \InvalidArgumentException
     */
    public static function call($container, $callback, array $parameters = [], $defaultMethod = null)
    {
        if (is_string($callback) && !$defaultMethod && method_exists($callback, '__invoke')) {
            $defaultMethod = '__invoke';
        }

        if (static::isCallableWithAtSign($callback) || $defaultMethod) {
            return static::callClass($container, $callback, $parameters, $defaultMethod);
        }

        if (\is_array($callback)) {
            if (\is_string($callback[0]) && !\is_callable($callback)) {
                $callback[0] = $container->make($callback[0]);
            }

            return static::callCallableArray($container, $callback, $parameters);
        }

        // closures, invokable objects, functions and Class::method strings: method bindings never applied to them
        return $callback(...\array_values(static::getMethodDependencies($container, $callback, $parameters)));
    }

    /**
     * Call the given callable and inject its dependencies.
     * @throws BindingResolutionException
     * @throws \ReflectionException
     */
    public static function callCallableArray(Container $container, array $callable, array $parameters = []): mixed
    {
        // inlined: no closure and no extra frames per controller call
        if (
            $container->hasMethodBindings()
            && $container->hasMethodBinding($method = static::normalizeMethod($callable))
        ) {
            return $container->callMethodBinding($method, $callable[0]);
        }

        return $callable(...\array_values(static::getMethodDependencies($container, $callable, $parameters)));
    }

    /**
     * Get all dependencies for construct.
     *
     * @throws \ReflectionException
     * @throws BindingResolutionException
     */
    public static function getConstructDependencies(
        Container $container,
        string $classFqn,
        array $assocArrayParameters = []
    ): array {
        return static::getMethodDependencies($container, [$classFqn, '__construct'], $assocArrayParameters);
    }

    /**
     * Call a string reference to a class using Class@method syntax.
     *
     * @param Container $container
     * @param string $target
     * @param array $parameters
     * @param string|null $defaultMethod
     * @return mixed
     *
     * @throws \InvalidArgumentException
     */
    protected static function callClass($container, $target, array $parameters = [], $defaultMethod = null)
    {
        $segments = \explode('@', $target);

        // We will assume an @ sign is used to delimit the class name from the method
        // name. We will split on this @ sign and then build a callable array that
        // we can pass right back into the "call" method for dependency binding.
        $method = (string)($segments[1] ?? $defaultMethod);

        if ('' === $method) {
            throw new InvalidArgumentException('Method not provided.');
        }

        // "@method" and "Class@a@b" are typos: nothing is built for them
        if ('' === $segments[0] || isset($segments[2])) {
            throw new InvalidArgumentException('Invalid Class@method: ' . $target);
        }

        return static::callCallableArray($container, [$container->make($segments[0]), $method], $parameters);
    }

    /**
     * Normalize the given callback into a Class@method string.
     *
     * @param callable $callback
     * @return string
     */
    protected static function normalizeMethod($callback)
    {
        $class = \is_string($callback[0]) ? $callback[0] : \get_class($callback[0]);

        return "{$class}@{$callback[1]}";
    }

    /**
     * Get all dependencies for a given method.
     *
     * @param Container $container
     * @param callable|string|array $callback
     * @param array $parameters
     * @return array
     *
     * @throws \ReflectionException
     * @throws BindingResolutionException
     */
    protected static function getMethodDependencies($container, $callback, array $parameters = [])
    {
        $dependencies = [];

        if (!\is_array($callback)) {
            $callback = static::getPreparedCallback($callback);
        }

        if (\is_array($callback)) {
            $classFqn = \reset($callback);

            if (\is_object($classFqn)) {
                $classFqn = $classFqn::class;
            }

            $method = \next($callback);

            if (\is_string($classFqn) && \is_string($method)) {
                foreach (
                    self::getAndCachePrecompiledAutoWiringClassMethodParametersMapForClassAndMethod($classFqn, $method)
                        as $name => $map
                ) {
                    static::addDependencyWithoutReflectionForCallParameter(
                        $container,
                        $parameters,
                        $dependencies,
                        $name,
                        $map,
                        $classFqn,
                        $method
                    );
                }

                return \array_merge($dependencies, \array_values($parameters));
            }
        }

        foreach (static::getCallReflectorWithPreparedCallback($callback)->getParameters() as $parameter) {
            static::addDependencyForCallParameter($container, $parameter, $parameters, $dependencies);
        }

        return array_merge($dependencies, array_values($parameters));
    }

    /**
     * Get the proper reflection instance for the given callback.
     *
     * @throws \ReflectionException
     */
    protected static function getCallReflectorWithPreparedCallback(
        \Closure|string|array $callback
    ): \ReflectionFunctionAbstract {
        return is_array($callback)
            ? new ReflectionMethod(\reset($callback), \next($callback))
            : new ReflectionFunction($callback);
    }

    protected static function getPreparedCallback(object|string|array $callback): \Closure|string|array
    {
        if (is_string($callback) && str_contains($callback, '::')) {
            return \explode('::', $callback);
        }

        if (is_object($callback) && !$callback instanceof Closure) {
            return [$callback, '__invoke'];
        }

        return $callback;
    }

    /**
     * @throws BindingResolutionException
     * @see static::$precompiledAutoWiringClassMethodParametersMap for $parameterMap
     *   [
     *     'c' => string, // can not exist
     *     'v' => bool, // can not exist
     *     'o' => bool, // can not exist
     *     'd' => mixed, // can not exist
     *   ]
     */
    protected static function addDependencyWithoutReflectionForCallParameter(
        Container $container,
        array &$parameters,
        array &$dependencies,
        string $name,
        array $parameterMap,
        string $classFqn,
        string $method,
    ): void {
        if (\array_key_exists($name, $parameters)) {
            $dependencies[] = $parameters[$name];
            unset($parameters[$name]);

            return;
        }

        if (isset($parameterMap['c'])) {
            if (\array_key_exists($parameterMap['c'], $parameters)) {
                $dependencies[] = $parameters[$parameterMap['c']];
                unset($parameters[$parameterMap['c']]);

                return;
            }

            try {
                if ($parameterMap['v'] ?? false) {
                    // is variadic
                    $variadic = $container->make($parameterMap['c']);
                    $dependencies = \array_merge($dependencies, \is_array($variadic) ? $variadic : [$variadic]);

                    return;
                }

                if (
                    $container::DEFAULT_PARAMETER_TAKES_PRECEDENCE_WHEN_AUTOWIRING
                    && \array_key_exists('d', $parameterMap)
                    && !$container->has($parameterMap['c'])
                ) {
                    // has default
                    $dependencies[] = static::getParameterDefaultValue($parameterMap, $classFqn, $method, $name);

                    return;
                }

                $dependencies[] = $container->make($parameterMap['c']);

                return;
            } catch (BindingResolutionException $bindingResolutionException) {
            }
        }

        if (\array_key_exists('d', $parameterMap)) {
            // has default
            $dependencies[] = static::getParameterDefaultValue($parameterMap, $classFqn, $method, $name);

            return;
        }

        if (!($parameterMap['o'] ?? false)) {
            if (isset($bindingResolutionException)) {
                throw $bindingResolutionException;
            }

            // is not optional
            $message = 'Unable to resolve dependency [' . $name . '] in class ' . $classFqn . '::' . $method;

            throw new BindingResolutionException($message);
        }
    }

    /**
     * Get the dependency for the given call parameter.
     *
     * @param Container $container
     * @param \ReflectionParameter $parameter
     * @param array $parameters
     * @param array $dependencies
     * @return void
     *
     * @throws \MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException
     */
    protected static function addDependencyForCallParameter(
        $container,
        $parameter,
        array &$parameters,
        &$dependencies
    ) {
        if (array_key_exists($paramName = $parameter->getName(), $parameters)) {
            $dependencies[] = $parameters[$paramName];

            unset($parameters[$paramName]);

            return;
        }

        if (\is_string($className = Util::getParameterClassName($parameter))) {
            if (\array_key_exists($className, $parameters)) {
                $dependencies[] = $parameters[$className];

                unset($parameters[$className]);

                return;
            }

            try {
                if ($parameter->isVariadic()) {
                    $variadic = $container->make($className);
                    $dependencies = \array_merge($dependencies, \is_array($variadic) ? $variadic : [$variadic]);

                    return;
                }

                if (
                    $container::DEFAULT_PARAMETER_TAKES_PRECEDENCE_WHEN_AUTOWIRING
                    && $parameter->isDefaultValueAvailable()
                    && !$container->has($className)
                ) {
                    // same rule as for cached class methods (closures and functions are resolved here)
                    $dependencies[] = $parameter->getDefaultValue();

                    return;
                }

                $dependencies[] = $container->make($className);

                return;
            } catch (BindingResolutionException $bindingResolutionException) {
            }
        }

        if ($parameter->isDefaultValueAvailable()) {
            $dependencies[] = $parameter->getDefaultValue();

            return;
        }

        if (!$parameter->isOptional()) {
            if (isset($bindingResolutionException)) {
                throw $bindingResolutionException;
            }

            // a function or a closure outside a class has no declaring class
            $message = "Unable to resolve dependency [{$parameter}] in " . (
                null === ($class = $parameter->getDeclaringClass())
                    ? 'function ' . $parameter->getDeclaringFunction()->getName()
                    : 'class ' . $class->getName()
            );

            throw new BindingResolutionException($message);
        }
    }

    /**
     * Determine if the given string is in Class@method syntax.
     *
     * @param mixed $callback
     * @return bool
     */
    protected static function isCallableWithAtSign($callback)
    {
        return is_string($callback) && str_contains($callback, '@');
    }

    /**
     * Use this method to check if the map is cached or not
     * @throws \ReflectionException
     * @see self::getAndCachePrecompiledAutoWiringClassMethodParametersMapForClassAndMethod
     */
    public static function getAutowiringCache(string $classFqn, string $method): ?array
    {
        $nameSpace = Container::getCachedFileContentsFromMemory(Container::AUTOWIRING_PHP);

        if ($nameSpace === null || !($nameSpace[self::MACROPAY_SOLUTIONS_FRAMEWORK_AUTOWIRING_NS] ?? false)) {
            return null;
        }

        return static::getAndCachePrecompiledAutoWiringClassMethodParametersMapForClassAndMethod($classFqn, $method);
    }

    public static function getParameterDefaultValue(
        array $parameterMap,
        string $classFqn,
        string $method,
        string $name
    ): mixed {
        if (!isset($parameterMap['r'])) {
            return $parameterMap['d'] ?? null;
        }

        return (new \ReflectionParameter([$classFqn, $method], $name))->getDefaultValue();
    }

    public static function getHashedAutowireClass(string $class): string
    {
        return 'Class_' . \hash('sha256', \ltrim($class, '\\'));
    }
}
