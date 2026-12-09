<?php

namespace MacropaySolutions\Kernel\Tests\Http\Middleware;

use MacropaySolutions\Kernel\Http\Middleware\TrustProxies;
use MacropaySolutions\Kernel\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A trusted proxy can pass a client's X-Forwarded-Prefix through, and it became the start of every generated URL
 * (another host, markup in the password reset mail).
 */
class TrustProxiesForwardedPrefixTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], -1);

        parent::tearDown();
    }

    public static function validPrefixes(): array
    {
        return [
            ['/prefix', '/prefix'],
            ['/prefix/', '/prefix'],
            ['/api/v1.0', '/api/v1.0'],
            ['/caf%C3%A9', '/caf%C3%A9'],
            ['/', ''],
            ['/first, /second', '/first'],
            ['prefix', '/prefix'],
            ['@evil.example', '/@evil.example'],
            ['.evil.example', '/.evil.example'],
        ];
    }

    public static function invalidPrefixes(): array
    {
        return [
            ['//evil.example'],
            ['/prefix//evil'],
            ['/\\evil.example'],
            ['/prefix?evil'],
            ['/prefix#evil'],
            ['/pre fix'],
            ["/prefix\nevil"],
            ['/![x](http://evil.example'],
            ['/prefix, /![x](http://evil.example'],
            ['/"><script>'],
        ];
    }

    #[DataProvider('validPrefixes')]
    public function testAPathPrefixIsUsed(string $prefix, string $expected): void
    {
        $this->handle($prefix, function (Request $request) use ($expected): void {
            $this->assertSame($expected, $request->getBaseUrl());
            $this->assertSame('https://example.com' . $expected, $request->root());
        });
    }

    #[DataProvider('invalidPrefixes')]
    public function testAnythingElseIsDropped(string $prefix): void
    {
        $this->handle($prefix, function (Request $request): void {
            $this->assertSame('', $request->getBaseUrl());
            $this->assertSame('https://example.com', $request->root());
            $this->assertFalse($request->headers->has('X-Forwarded-Prefix'));
        });
    }

    private function handle(string $prefix, \Closure $assertions): void
    {
        $middleware = new class () extends TrustProxies {
            protected $proxies = '*';
        };
        $request = Request::create('https://example.com/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_PREFIX' => $prefix,
        ]);

        $middleware->handle($request, static function (Request $request) use ($assertions): void {
            $assertions($request);
        });
    }
}
