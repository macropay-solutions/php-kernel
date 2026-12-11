<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Http\Request;
use MacropaySolutions\Framework\Routing\Controller as FrameworkController;
use PHPUnit\Framework\TestCase;

/**
 * A method binding replaces the call of that method only, for controller actions and container calls alike; without
 * any binding the Class@method key is not even built.
 */
class MethodBindingTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testActionsRunNormallyWithoutBindings(): void
    {
        $app = $this->app();

        $this->assertFalse($app->hasMethodBindings());
        $this->assertSame('plain 1', $this->get($app, '/plain/1'));
        $this->assertSame('static 2', $this->get($app, '/static/2'));
        $this->assertSame('mw:framework 3', $this->get($app, '/framework/3'));
    }

    public function testABindingReplacesOnlyTheBoundControllerAction(): void
    {
        $app = $this->app();
        $app->bindMethod([MethodBindingTestPlainController::class, 'show'], [MethodBindingTestBinder::class, 'handle']);

        $this->assertTrue($app->hasMethodBindings());
        $this->assertSame('bound ' . MethodBindingTestPlainController::class, $this->get($app, '/plain/1'));
        $this->assertSame('static 2', $this->get($app, '/static/2'));
        $this->assertSame('mw:framework 3', $this->get($app, '/framework/3'));
    }

    public function testABoundFrameworkControllerActionStillRunsThroughItsMiddleware(): void
    {
        $app = $this->app();
        $app->bindMethod(
            MethodBindingTestFrameworkController::class . '@show',
            [MethodBindingTestBinder::class, 'handle']
        );

        $this->assertSame(
            'mw:bound ' . MethodBindingTestFrameworkController::class,
            $this->get($app, '/framework/3')
        );
    }

    public function testContainerCallsUseTheBindingToo(): void
    {
        $app = $this->app();

        $this->assertSame('plain x', $app->call(MethodBindingTestPlainController::class . '@show', ['id' => 'x']));

        $app->bindMethod([MethodBindingTestPlainController::class, 'show'], [MethodBindingTestBinder::class, 'handle']);

        $this->assertSame(
            'bound ' . MethodBindingTestPlainController::class,
            $app->call(MethodBindingTestPlainController::class . '@show', ['id' => 'x'])
        );
        $this->assertSame(
            'bound ' . MethodBindingTestPlainController::class,
            $app->call([new MethodBindingTestPlainController(), 'show'], ['id' => 'x'])
        );
    }

    public function testAnEmptyMethodIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Method not provided.');

        $this->app()->call(MethodBindingTestPlainController::class . '@');
    }

    private function app(): Application
    {
        $app = new Application();
        $app->routeMiddleware(['binding-test' => MethodBindingTestMiddleware::class]);
        $app->router->get('/plain/{id}', MethodBindingTestPlainController::class . '@show');
        $app->router->get('/static/{id}', MethodBindingTestPlainController::class . '@staticShow');
        $app->router->get('/framework/{id}', MethodBindingTestFrameworkController::class . '@show');

        return $app;
    }

    private function get(Application $app, string $uri): string
    {
        return (string)$app->handle(Request::create($uri))->getContent();
    }
}

class MethodBindingTestPlainController
{
    public function show(string $id): string
    {
        return 'plain ' . $id;
    }

    public static function staticShow(string $id): string
    {
        return 'static ' . $id;
    }
}

class MethodBindingTestFrameworkController extends FrameworkController
{
    public function __construct()
    {
        $this->middleware('binding-test');
    }

    public function show(string $id): string
    {
        return 'framework ' . $id;
    }
}

class MethodBindingTestMiddleware
{
    public function handle($request, \Closure $next)
    {
        $response = $next($request);
        $response->setContent('mw:' . $response->getContent());

        return $response;
    }
}

class MethodBindingTestBinder
{
    public static function handle(object $instance): string
    {
        return 'bound ' . $instance::class;
    }
}
