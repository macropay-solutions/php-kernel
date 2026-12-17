<?php

namespace MacropaySolutions\Kernel\Tests\Queue;

use MacropaySolutions\Kernel\Config\Repository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Queue\ShouldBeUnique;
use MacropaySolutions\Kernel\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use MacropaySolutions\Kernel\Queue\CallQueuedCallable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QueueUniqueIdKeyTest extends TestCase
{
    private ?Container $previous;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container = new Container();
        $container->instance('config', new Repository(['app' => ['key' => \str_repeat('k', 32)]]));
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    public static function sources(): array
    {
        return [[QueueUniqueIdKeyTestJob::class], [QueueUniqueIdKeyTestUntilProcessingJob::class]];
    }

    #[DataProvider('sources')]
    public function testTheDefaultUniqueIdDoesNotExposeAPlainHashOfTheArguments(string $source): void
    {
        $args = ['phone' => '+40700000000', 'otp' => '493817'];
        $uniqueId = CallQueuedCallable::createFrom($source, [$source, 'handle', $args])->uniqueId();

        $this->assertStringNotContainsString(\hash('sha256', \json_encode($args)), $uniqueId);
        $this->assertSame(
            $uniqueId,
            CallQueuedCallable::createFrom($source, [$source, 'handle', $args])->uniqueId()
        );
        $this->assertNotSame(
            $uniqueId,
            CallQueuedCallable::createFrom($source, [$source, 'handle', ['otp' => '493818'] + $args])->uniqueId()
        );
    }

    public function testWithoutAKeyTheDefaultUniqueIdIsStillBuilt(): void
    {
        Container::setInstance(new Container());
        $source = QueueUniqueIdKeyTestJob::class;
        $args = ['otp' => '493817'];

        $this->assertSame(
            $source . '@handle:' . \hash('sha256', \json_encode($args)),
            CallQueuedCallable::createFrom($source, [$source, 'handle', $args])->uniqueId()
        );
    }
}

class QueueUniqueIdKeyTestJob implements ShouldBeUnique
{
    public function handle(string $phone = '', string $otp = ''): void
    {
    }
}

class QueueUniqueIdKeyTestUntilProcessingJob implements ShouldBeUniqueUntilProcessing
{
    public function handle(string $phone = '', string $otp = ''): void
    {
    }
}
