<?php

namespace MacropaySolutions\Kernel\Tests\Http;

use MacropaySolutions\Kernel\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A JSON body with colliding integer keys made json_decode() quadratic: bodies over max_input_vars are rejected.
 */
class HttpSessionJsonBodyLimitTest extends TestCase
{
    private static mixed $server = null;

    private static int $port = 0;

    private static string $directory = '';

    public static function setUpBeforeClass(): void
    {
        self::$directory = \sys_get_temp_dir() . '/http-session-json-' . \bin2hex(\random_bytes(4));
        \mkdir(self::$directory);
        \file_put_contents(self::$directory . '/index.php', \sprintf(
            <<<'PHP'
<?php
require %s;
$app = new MacropaySolutions\Framework\Application();
try {
    echo 'ok:' . \count(MacropaySolutions\Kernel\Http\Request::capture()->request->all());
} catch (\Throwable $e) {
    echo 'status:' . (new MacropaySolutions\Framework\Exceptions\Handler())
        ->render($app->make('request'), $e)->getStatusCode();
}
PHP,
            \var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true)
        ));

        self::$port = \random_int(20000, 60000);
        self::$server = \proc_open(
            [\PHP_BINARY, '-d', 'max_input_vars=1000', '-S', '127.0.0.1:' . self::$port, 'index.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            self::$directory
        );

        for ($attempt = 0; $attempt < 50; $attempt++) {
            if (false !== ($socket = @\fsockopen('127.0.0.1', self::$port))) {
                \fclose($socket);

                return;
            }

            \usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (\is_resource(self::$server)) {
            \proc_terminate(self::$server);
            \proc_close(self::$server);
        }

        @\unlink(self::$directory . '/index.php');
        @\rmdir(self::$directory);
    }

    private function post(string $body, string $method = 'POST'): string
    {
        if (false === ($socket = @\fsockopen('127.0.0.1', self::$port))) {
            $this->markTestSkipped('The built-in server is not reachable.');
        }

        \fclose($socket);

        return (string)\file_get_contents('http://127.0.0.1:' . self::$port . '/', false, \stream_context_create([
            'http' => [
                'method' => $method,
                'header' => "Content-Type: application/json\r\n",
                'content' => $body,
                'ignore_errors' => true,
            ],
        ]));
    }

    private static function object(int $keys, int $shift = 16): string
    {
        $members = \array_map(static fn(int $i): string => '"' . ($i << $shift) . '":0', \range(0, $keys - 1));

        return '{' . \implode(',', $members) . '}';
    }

    public function testABodyWithMoreElementsThanMaxInputVarsIsABadRequest(): void
    {
        $this->assertSame('status:400', $this->post(self::object(1001)));
        $this->assertSame('status:400', $this->post(self::object(1001), 'GET'));
    }

    public function testABodyWithinTheLimitIsDecoded(): void
    {
        $this->assertSame('ok:1000', $this->post(self::object(1000, 0)));
    }

    public function testCommasInsideStringsAreNotCounted(): void
    {
        $body = \json_encode(['text' => \str_repeat('a, "b", \\', 5000), 'list' => \range(1, 10)]);

        $this->assertSame('ok:2', $this->post($body));
    }

    #[DataProvider('bodies')]
    public function testTheCountIsMadeOnStructuralCommasOnly(string $json, bool $tooMany): void
    {
        $this->assertSame($tooMany, Request::hasTooManyJsonElements($json, 3));
    }

    public static function bodies(): array
    {
        return [
            'three elements' => ['[1,2,3]', false],
            'four elements' => ['[1,2,3,4]', true],
            'nested four' => ['{"a":[1,2],"b":{"c":3,"d":4}}', true],
            'commas in a string' => ['["a,b,c,d,e",1]', false],
            'escaped quote' => ['["a\\",b,c,d,e",1]', false],
            'escaped backslash' => ['["a\\\\",1,2,3]', true],
            'unicode escape' => ['["\\u0022,,,,",1]', false],
        ];
    }
}
