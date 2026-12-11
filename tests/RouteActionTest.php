<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * A route action is a Controller@method string: an invokable class name defaults to __invoke, an object action is
 * refused and never runs, a non-public method is never called.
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
