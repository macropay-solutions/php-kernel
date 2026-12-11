<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * A route action is a Controller@method string: an invokable class name defaults to __invoke, an object action is
 * refused and never runs, a non-public method is never called and a malformed action builds nothing.
 */
class RouteActionTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testControllerMethodAndInvokableClassAreDispatched(): void
    {
        $app = new Application();
        $app->router->get('/method/{id}', 'RouteActionTestController@show');
        $app->router->get('/invoke/{id}', 'RouteActionTestInvokable');

        $this->assertSame('show 5', $app->handle(Request::create('/method/5'))->getContent());
        $this->assertSame('invoke 7', $app->handle(Request::create('/invoke/7'))->getContent());
    }

    public function testAnObjectActionIsRefusedAndDoesNotRun(): void
    {
        $app = new Application();
        $app->router->get('/object/{id}', new RouteActionTestInvokable());

        $response = $app->handle(Request::create('/object/9'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('invoke 9', (string)$response->getContent());
    }

    public static function malformedActions(): array
    {
        return [
            'empty method' => ['RouteActionTestCounted@'],
            'empty class' => ['@show'],
            'extra segment' => ['RouteActionTestCounted@show@more'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedActions')]
    public function testAMalformedActionIsRefusedWithoutBuildingTheController(string $uses): void
    {
        RouteActionTestCounted::$built = 0;
        $app = new Application();
        $app->router->get('/malformed', $uses);

        $this->assertSame(500, $app->handle(Request::create('/malformed'))->getStatusCode());
        $this->assertSame(0, RouteActionTestCounted::$built);
    }

    public static function malformedTargets(): array
    {
        return [
            'empty method' => ['RouteActionTestCounted@', 'Method not provided.'],
            'empty class' => ['@show', 'Invalid Class@method: @show'],
            'extra segment' => [
                'RouteActionTestCounted@show@more',
                'Invalid Class@method: RouteActionTestCounted@show@more',
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedTargets')]
    public function testAMalformedContainerCallIsRefusedWithoutBuildingTheClass(string $target, string $message): void
    {
        RouteActionTestCounted::$built = 0;

        try {
            (new Application())->call($target, [], '__invoke');
            $this->fail('No exception for ' . $target);
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }

        $this->assertSame(0, RouteActionTestCounted::$built);
    }

    public function testABoundRouteActionIsCalledThroughItsBinding(): void
    {
        $app = new Application();
        $app->router->get('/method/{id}', 'RouteActionTestController@show');
        $app->bindMethod(
            [RouteActionTestController::class, 'show'],
            [RouteActionTestBinder::class, 'handle']
        );

        $this->assertSame('bound', $app->handle(Request::create('/method/5'))->getContent());
    }

    public function testANonPublicMethodIsNotCalled(): void
    {
        $app = new Application();
        $app->router->get('/hidden', 'RouteActionTestController@hidden');

        $this->assertSame(500, $app->handle(Request::create('/hidden'))->getStatusCode());
    }
}

class RouteActionTestController
{
    public function show(string $id): string
    {
        return 'show ' . $id;
    }

    protected function hidden(): string
    {
        return 'hidden';
    }
}

class RouteActionTestInvokable
{
    public function __invoke(string $id): string
    {
        return 'invoke ' . $id;
    }
}

class RouteActionTestCounted
{
    public static int $built = 0;

    public function __construct()
    {
        self::$built++;
    }

    public function show(): string
    {
        return 'counted';
    }

    public function __invoke(): string
    {
        return 'counted';
    }
}

class RouteActionTestBinder
{
    public static function handle(object $instance): string
    {
        return 'bound';
    }
}
