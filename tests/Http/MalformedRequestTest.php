<?php

namespace MacropaySolutions\Kernel\Tests\Http;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Framework\Exceptions\Handler;
use MacropaySolutions\Framework\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;

/**
 * Malformed client input is answered like any other client error: an array _method or an invalid method
 * override was thrown before the exception handler could render it (uncaught 500, reported every time).
 */
class MalformedRequestTest extends TestCase
{
    protected function tearDown(): void
    {
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testAnArrayMethodOverrideIsIgnored(): void
    {
        $app = new Application();
        $app->router->post('/', MalformedRequestTestController::class . '@post');

        $response = $app->handle(Request::create('/', 'POST', ['_method' => ['PUT']]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('post', $response->getContent());
    }

    public function testAnInvalidMethodOverrideIsRendered(): void
    {
        $app = new Application();
        $app->router->post('/', MalformedRequestTestController::class . '@post');

        $request = Request::create('/', 'POST');
        $request->headers->set('X-HTTP-METHOD-OVERRIDE', 'G E T');

        $this->assertSame(404, $app->handle($request)->getStatusCode());
    }

    public function testMalformedInputIsABadRequestAndNotReported(): void
    {
        $app = new Application();
        $handler = new Handler();
        $exception = new BadRequestException('Input value "x" contains a non-scalar value.');

        $this->assertFalse($handler->shouldReport($exception));
        $this->assertSame(400, $handler->render($app->make('request'), $exception)->getStatusCode());
    }

    public function testAMissingSessionIsAServerErrorAndReported(): void
    {
        $app = new Application();
        $handler = new Handler();
        $exception = new SessionNotFoundException();

        $this->assertTrue($handler->shouldReport($exception));
        $this->assertSame(500, $handler->render($app->make('request'), $exception)->getStatusCode());
    }

    public function testTheCodeOfOtherExceptionsIsNotShown(): void
    {
        $app = new Application();
        $app->make('config')->set('app.debug', false);
        $exception = new \PDOException('SQLSTATE[08S01]: Communication link failure');
        $codeProperty = new \ReflectionProperty(\Exception::class, 'code');
        $codeProperty->setValue($exception, '08S01');

        $response = (new Handler())->render(Request::create('/', 'GET'), $exception);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('500: ', $response->getContent());
        $this->assertStringNotContainsString('08S01', $response->getContent());
    }
}

class MalformedRequestTestController
{
    public function post(): string
    {
        return 'post';
    }
}
