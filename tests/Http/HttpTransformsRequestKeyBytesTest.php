<?php

namespace MacropaySolutions\Kernel\Tests\Http;

use MacropaySolutions\Kernel\Http\Middleware\TrimStrings;
use MacropaySolutions\Kernel\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class HttpTransformsRequestKeyBytesTest extends TestCase
{
    protected function tearDown(): void
    {
        TrimStrings::flushState();

        parent::tearDown();
    }

    public function testALongKeyRepeatedAsPrefixIsRejected(): void
    {
        $request = Request::create('/', 'POST', [\str_repeat('k', 1024 * 1024) => \array_fill(0, 30, ' v ')]);

        try {
            (new TrimStrings())->handle($request, static fn(): string => 'next');
            $this->fail('The request was not rejected.');
        } catch (HttpException $e) {
            $this->assertSame(413, $e->getStatusCode());
        }
    }

    public function testNormalRequestsAreStillTransformed(): void
    {
        $request = Request::create('/', 'POST', ['user' => ['name' => ' Ana ', 'tags' => [' a ', ' b ']]]);

        (new TrimStrings())->handle($request, static fn(): string => 'next');

        $this->assertSame(['user' => ['name' => 'Ana', 'tags' => ['a', 'b']]], $request->request->all());
    }

    public function testTheBudgetIsResetForEachRequest(): void
    {
        $middleware = new TrimStrings();
        $data = [\str_repeat('k', 1024 * 1024) => \array_fill(0, 10, ' v ')];

        foreach ([1, 2, 3] as $ignored) {
            $request = Request::create('/', 'POST', $data);
            $middleware->handle($request, static fn(): string => 'next');

            $this->assertSame(\array_fill(0, 10, 'v'), $request->request->all()[\str_repeat('k', 1024 * 1024)]);
        }
    }
}
