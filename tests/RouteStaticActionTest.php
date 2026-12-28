<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Http\Request;
use MacropaySolutions\Framework\Routing\Controller;
use MacropaySolutions\Kernel\Http\Request as KernelRequest;
use PHPUnit\Framework\TestCase;

/**
 * A route flagged static calls its static action without building the controller: the constructor and the
 * controller middleware are skipped, the route middleware still runs and the action gets its dependencies and
 * route parameters. A static route to a method that cannot be called statically, or to a method binding, is refused
 * when the route is added.
 */
class RouteStaticActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RouteStaticActionTestController::$constructed = 0;
        RouteStaticActionTestMiddleware::$ran = [];
    }

    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testAStaticRouteDoesNotBuildTheController(): void
    {
        $app = new Application();
        $app->router->get('/static/{id}', [
            'uses' => [RouteStaticActionTestController::class, 'show'],
            'static' => true,
        ]);
        $app->router->get('/instance/{id}', [RouteStaticActionTestController::class, 'show']);

        $this->assertSame('show 5 /static/5', $app->handle(Request::create('/static/5'))->getContent());
        $this->assertSame(0, RouteStaticActionTestController::$constructed);

        $this->assertSame('show 7 /instance/7', $app->handle(Request::create('/instance/7'))->getContent());
        $this->assertSame(1, RouteStaticActionTestController::$constructed);
    }

    public function testTheRouteMiddlewareRunsAndTheControllerMiddlewareIsSkipped(): void
    {
        $app = new Application();
        $app->router->get('/static', [
            'uses' => RouteStaticActionTestController::class . '@plain',
            'static' => true,
            'middleware' => RouteStaticActionTestMiddleware::class . ':route',
        ]);
        $app->router->get('/instance', [
            'uses' => RouteStaticActionTestController::class . '@plain',
            'middleware' => RouteStaticActionTestMiddleware::class . ':route',
        ]);

        $this->assertSame('plain', $app->handle(Request::create('/static'))->getContent());
        $this->assertSame(['route'], RouteStaticActionTestMiddleware::$ran);

        RouteStaticActionTestMiddleware::$ran = [];

        $this->assertSame('plain', $app->handle(Request::create('/instance'))->getContent());
        $this->assertSame(['route', 'controller'], RouteStaticActionTestMiddleware::$ran);
    }

    public function testANonStaticMethodIsRefusedWhenTheRouteIsAdded(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A static route uses must be callable');

        (new Application())->router->get('/x', [
            'uses' => [RouteStaticActionTestController::class, 'instance'],
            'static' => true,
        ]);
    }

    public function testAMissingOrNonPublicMethodIsRefusedWhenTheRouteIsAdded(): void
    {
        $app = new Application();
        $refused = [];

        foreach (['missing', 'hidden'] as $method) {
            try {
                $app->router->get('/' . $method, [
                    'uses' => RouteStaticActionTestController::class . '@' . $method,
                    'static' => true,
                ]);
            } catch (\InvalidArgumentException) {
                $refused[] = $method;
            }
        }

        $this->assertSame(['missing', 'hidden'], $refused);
    }

    public function testAMethodBindingOnTheActionIsRefusedWhenTheRouteIsAdded(): void
    {
        $app = new Application();
        $app->bindMethod(
            [RouteStaticActionTestController::class, 'plain'],
            [RouteStaticActionTestBinder::class, 'bind']
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A static route cannot use a method binding: ' . RouteStaticActionTestController::class . '@plain'
        );

        $app->router->get('/x', ['uses' => RouteStaticActionTestController::class . '@plain', 'static' => true]);
    }

    public function testAMethodBindingOnAnotherMethodDoesNotBlockAStaticRoute(): void
    {
        $app = new Application();
        $app->bindMethod(
            [RouteStaticActionTestController::class, 'instance'],
            [RouteStaticActionTestBinder::class, 'bind']
        );
        $app->router->get('/static/{id}', [
            'uses' => RouteStaticActionTestController::class . '@show',
            'static' => true,
        ]);

        $this->assertSame('show 3 /static/3', $app->handle(Request::create('/static/3'))->getContent());
        $this->assertSame(0, RouteStaticActionTestController::$constructed);
    }
}

class RouteStaticActionTestController extends Controller
{
    public static int $constructed = 0;

    public function __construct()
    {
        self::$constructed++;
        $this->middleware(RouteStaticActionTestMiddleware::class . ':controller');
    }

    public static function show(KernelRequest $request, string $id): string
    {
        return 'show ' . $id . ' ' . $request->getPathInfo();
    }

    public static function plain(): string
    {
        return 'plain';
    }

    public function instance(): string
    {
        return 'instance';
    }

    protected static function hidden(): string
    {
        return 'hidden';
    }
}

class RouteStaticActionTestMiddleware
{
    public static array $ran = [];

    public function handle($request, \Closure $next, string $tag): mixed
    {
        self::$ran[] = $tag;

        return $next($request);
    }
}

class RouteStaticActionTestBinder
{
    public static function bind(object|string $target, $container): string
    {
        return 'bound';
    }
}
