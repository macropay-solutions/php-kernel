<?php

namespace MacropaySolutions\Kernel\Tests\Broadcasting;

use MacropaySolutions\Kernel\Broadcasting\BroadcastManager;
use MacropaySolutions\Kernel\Broadcasting\Broadcasters\PusherBroadcaster;
use MacropaySolutions\Kernel\Http\JsonResponse;
use MacropaySolutions\Kernel\Http\Request;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use Pusher\Pusher;

/**
 * A JSONP auth response can be loaded by another site as a script and leak the channel auth token,
 * so the "callback" parameter is honoured only when the connection enables it.
 */
class PusherBroadcasterJsonpTest extends ApplicationTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once \dirname(__DIR__) . '/Fixtures/PusherStub.php';
    }

    public function testCallbackIsIgnoredByDefault(): void
    {
        $response = $this->broadcaster()->validAuthenticationResponse($this->request(), true);

        $this->assertIsArray($response);
        $this->assertArrayHasKey('auth', $response);
    }

    public function testCallbackIsHonouredWhenEnabled(): void
    {
        $response = $this->broadcaster()->allowJsonp()->validAuthenticationResponse($this->request(), true);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertStringContainsString('cb(', (string)$response->getContent());
    }

    public function testNoCallbackStaysJsonWhenEnabled(): void
    {
        $response = $this->broadcaster()->allowJsonp()->validAuthenticationResponse(
            $this->request(['callback' => null]),
            true
        );

        $this->assertIsArray($response);
        $this->assertArrayHasKey('auth', $response);
    }

    public function testManagerReadsTheConnectionOption(): void
    {
        $manager = new class ($this->app, $this->pusher()) extends BroadcastManager {
            public function __construct($app, private Pusher $stub)
            {
                parent::__construct($app);
            }

            public function pusher(array $config)
            {
                return $this->stub;
            }

            public function make(array $config): PusherBroadcaster
            {
                return $this->createPusherDriver($config);
            }
        };

        $this->assertIsArray($manager->make([])->validAuthenticationResponse($this->request(), true));
        $this->assertIsArray($manager->make(['jsonp' => 'false'])->validAuthenticationResponse($this->request(), true));
        $this->assertInstanceOf(
            JsonResponse::class,
            $manager->make(['jsonp' => true])->validAuthenticationResponse($this->request(), true)
        );
    }

    private function broadcaster(): PusherBroadcaster
    {
        return new PusherBroadcaster($this->pusher());
    }

    private function pusher(): Pusher
    {
        return new Pusher('key', 'secret', 'app');
    }

    private function request(array $overrides = []): Request
    {
        return Request::create('/broadcasting/auth', 'GET', \array_filter(
            $overrides + ['channel_name' => 'private-orders', 'socket_id' => '1.1', 'callback' => 'cb'],
            static fn (mixed $value): bool => null !== $value
        ));
    }
}
