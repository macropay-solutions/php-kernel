<?php

namespace MacropaySolutions\Kernel\Tests\FrameworkSrc;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FrameworkSrcRoutingTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public static function encodedSlashProvider(): array
    {
        return [
            'tree route' => ['/files/{name}', '/files/..%2Fsecret.env', 404, null],
            'tree route with explicit pattern' => ['/files/{name:[^/]+}', '/files/a%2Fb', 404, null],
            'complex route' => ['/dl/{name}.{ext}', '/dl/..%2Fsecret.env', 404, null],
            'tree route plain value' => ['/files/{name}', '/files/a%20b', 200, 'a b'],
            'complex route plain value' => ['/dl/{name}.{ext}', '/dl/a%20b.txt', 200, 'a b'],
            'greedy route' => ['/docs/{name:.*}', '/docs/a%2Fb/c', 200, 'a/b/c'],
            'complex pattern allowing slash' => ['/raw/{name:[^.]+}.{ext}', '/raw/a%2Fb.txt', 200, 'a/b'],
            'complex pattern refusing an encoded dot' => ['/raw/{name:[^.]+}.{ext}', '/raw/a%2Eb.txt', 404, null],
            'pattern containing the delimiter' => ['/tilde/{name:a~b}', '/tilde/a~b', 200, 'a~b'],
            'complex pattern escaping the delimiter' => ['/tilde/{name:a\\~b}.{ext}', '/tilde/a~b.txt', 200, 'a~b'],
            'pattern escaping the delimiter' => ['/tilde/{name:a\\~b}', '/tilde/a~b', 200, 'a~b'],
        ];
    }

    #[DataProvider('encodedSlashProvider')]
    public function testDecodedSlashMatchesOnlyPatternsThatAllowIt(
        string $route,
        string $uri,
        int $status,
        ?string $content
    ): void {
        $app = new Application();
        $app->router->get($route, FrameworkSrcRoutingTestController::class . '@show');

        $response = $app->handle(Request::create($uri, 'GET'));

        $this->assertSame($status, $response->getStatusCode());

        if (null !== $content) {
            $this->assertSame($content, $response->getContent());
        }
    }

    public function testAStaticRouteDoesNotHideAParameterRoute(): void
    {
        $app = new Application();
        $app->router->get('/users/me', FrameworkSrcRoutingTestController::class . '@admin');
        $app->router->get('/users/{name}/edit', FrameworkSrcRoutingTestController::class . '@show');

        $this->assertSame('admin', $app->handle(Request::create('/users/me'))->getContent());
        $this->assertSame('me', $app->handle(Request::create('/users/me/edit'))->getContent());
        $this->assertSame('x', $app->handle(Request::create('/users/x/edit'))->getContent());
        $this->assertSame(404, $app->handle(Request::create('/users/me/edit/more'))->getStatusCode());
    }

    public function testNamedRouteKeepsPortAndPathOfTheApplicationUrl(): void
    {
        $app = new Application();
        $app->make('config')->set('app.url', 'http://localhost:8000/sub/');
        $app->router->get(
            '/users/{name}',
            ['as' => 'user', 'uses' => FrameworkSrcRoutingTestController::class . '@show']
        );

        $this->assertSame('http://localhost:8000/sub/users/a', \route('user', ['name' => 'a']));
    }
}

class FrameworkSrcRoutingTestController
{
    public function show(string $name): string
    {
        return $name;
    }

    public function admin(): string
    {
        return 'admin';
    }
}
