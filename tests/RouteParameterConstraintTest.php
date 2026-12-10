<?php

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A route parameter pattern must match the whole decoded value: an alternation matched a value that only started
 * or ended with one of its options and a trailing encoded newline passed "$".
 */
class RouteParameterConstraintTest extends TestCase
{
    protected function tearDown(): void
    {
        restore_error_handler();
        restore_exception_handler();

        parent::tearDown();
    }

    public static function requests(): array
    {
        return [
            ['/items/active', 200, 'active'],
            ['/items/archived', 200, 'archived'],
            ['/items/activeX', 404, null],
            ['/items/Xarchived', 404, null],
            ['/users/5', 200, '5'],
            ['/users/5%0A', 404, null],
            ['/users/5abc', 404, null],
            ['/codes/ABC', 200, 'ABC'],
            ['/codes/ABC%0A', 404, null],
            ['/names/Jos%C3%A9', 200, 'José'],
        ];
    }

    #[DataProvider('requests')]
    public function testTheWholeParameterMustMatch(string $uri, int $status, ?string $content): void
    {
        $response = $this->app()->handle(Request::create($uri, 'GET'));

        $this->assertSame($status, $response->getStatusCode());

        if (null !== $content) {
            $this->assertSame($content, $response->getContent());
        }
    }

    public function testRoutesAreReconstructedWithTheirPatterns(): void
    {
        $uris = \array_column($this->app()->router->getAllRoutes(), 'uri');

        $this->assertContains('/items/{type:active|archived}', $uris);
        $this->assertContains('/users/{id:\d+}', $uris);
        $this->assertContains('/names/{name}', $uris);
    }

    private function app(): Application
    {
        $app = new Application();
        $app->router->get('/items/{type:active|archived}', 'RouteParameterConstraintTestController@type');
        $app->router->get('/users/{id:\d+}', 'RouteParameterConstraintTestController@id');
        $app->router->get('/codes/{code:[A-Z]{3}}', 'RouteParameterConstraintTestController@code');
        $app->router->get('/names/{name}', 'RouteParameterConstraintTestController@name');

        return $app;
    }
}

class RouteParameterConstraintTestController
{
    public function type(string $type): string
    {
        return $type;
    }

    public function id(string $id): string
    {
        return $id;
    }

    public function code(string $code): string
    {
        return $code;
    }

    public function name(string $name): string
    {
        return $name;
    }
}
