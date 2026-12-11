<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Contracts\Container\BindingResolutionException;
use PHPUnit\Framework\TestCase;

/**
 * Container calls without a method binding are made directly: closures, invokable objects, functions and static
 * Class::method strings get their dependencies, constructors are autowired, and an unresolvable parameter of a
 * global function is reported as a resolution error instead of a fatal error.
 */
class ContainerCallFastPathTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testNonArrayCallablesGetTheirDependencies(): void
    {
        $app = new Application();

        $closure = static fn(ContainerCallFastPathDep $d, string $v): string => 'closure ' . $v;

        $this->assertSame('closure x', $app->call($closure, ['v' => 'x']));
        $this->assertSame('invokable y', $app->call(new ContainerCallFastPathInvokable(), ['v' => 'y']));
        $this->assertSame('static z', $app->call(ContainerCallFastPathInvokable::class . '::make', ['v' => 'z']));
        $this->assertSame('first-class w', $app->call((new ContainerCallFastPathInvokable())->named(...), [
            'v' => 'w',
        ]));
    }

    public function testConstructorsAreAutowired(): void
    {
        $service = (new Application())->make(ContainerCallFastPathService::class);

        $this->assertInstanceOf(ContainerCallFastPathDep::class, $service->dep);
    }

    public function testAnUnresolvableFunctionParameterIsAResolutionError(): void
    {
        $this->expectException(BindingResolutionException::class);
        $this->expectExceptionMessage('in function container_call_fast_path_unresolvable');

        (new Application())->call('container_call_fast_path_unresolvable');
    }
}

class ContainerCallFastPathDep
{
}

class ContainerCallFastPathService
{
    public function __construct(public ContainerCallFastPathDep $dep)
    {
    }
}

class ContainerCallFastPathInvokable
{
    public function __invoke(ContainerCallFastPathDep $d, string $v): string
    {
        return 'invokable ' . $v;
    }

    public function named(ContainerCallFastPathDep $d, string $v): string
    {
        return 'first-class ' . $v;
    }

    public static function make(ContainerCallFastPathDep $d, string $v): string
    {
        return 'static ' . $v;
    }
}

// a global function: its parameters have no declaring class
function container_call_fast_path_unresolvable(int $missing): int
{
    return $missing;
}
