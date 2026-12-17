<?php

namespace MacropaySolutions\Kernel\Tests\FrameworkSrc;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Exceptions\Handler;
use MacropaySolutions\Framework\Http\Request;
use MacropaySolutions\Kernel\Auth\Access\AuthorizationException;
use MacropaySolutions\Kernel\View\ViewException;
use PHPUnit\Framework\TestCase;

class FrameworkSrcExceptionHandlerTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testViewExceptionRendersItsPreviousException(): void
    {
        $app = new Application();
        $app->make('config')->set('app.debug', false);
        $handler = new Handler();

        $forbidden = $handler->render(
            Request::create('/'),
            new ViewException('x', 0, 1, __FILE__, 1, new AuthorizationException('denied'))
        );
        $failed = $handler->render(
            Request::create('/'),
            new ViewException('x', 0, 1, __FILE__, 1, new \RuntimeException('db down'))
        );

        $this->assertSame(403, $forbidden->getStatusCode());
        $this->assertSame(500, $failed->getStatusCode());
        $this->assertStringNotContainsString('db down', $failed->getContent());
    }

    public function testRenderableExceptionReturningNullOrFalseFallsBackToTheDefaultRendering(): void
    {
        $app = new Application();
        $app->make('config')->set('app.debug', false);
        $handler = new Handler();

        foreach ([null, false] as $value) {
            $response = $handler->render(Request::create('/'), new FrameworkSrcExceptionHandlerRenderable($value));

            $this->assertSame(500, $response->getStatusCode());
        }
    }
}

class FrameworkSrcExceptionHandlerRenderable extends \RuntimeException
{
    public function __construct(private mixed $value)
    {
        parent::__construct('renderable');
    }

    public function render($request): mixed
    {
        return $this->value;
    }
}
