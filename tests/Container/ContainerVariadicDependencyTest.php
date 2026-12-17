<?php

namespace MacropaySolutions\Kernel\Tests\Container;

use MacropaySolutions\Kernel\Container\Container;
use PHPUnit\Framework\TestCase;

class ContainerVariadicDependencyTest extends TestCase
{
    public function testAClassTypedVariadicOfAMethodReceivesTheResolvedObject(): void
    {
        $result = (new Container())->call([new ContainerVariadicDependencyTestService(), 'handle']);

        $this->assertCount(1, $result);
        $this->assertInstanceOf(ContainerVariadicDependencyTestDependency::class, $result[0]);
    }

    public function testAClassTypedVariadicOfAClosureReceivesTheResolvedObject(): void
    {
        $result = (new Container())->call(
            static fn(ContainerVariadicDependencyTestDependency ...$dependencies): array => $dependencies
        );

        $this->assertCount(1, $result);
        $this->assertInstanceOf(ContainerVariadicDependencyTestDependency::class, $result[0]);
    }

    public function testAClassTypedVariadicBoundToAnArrayReceivesItsItems(): void
    {
        $container = new Container();
        $container->bind(
            ContainerVariadicDependencyTestDependency::class,
            [ContainerVariadicDependencyTestFactory::class, 'many']
        );

        $this->assertCount(2, $container->call([new ContainerVariadicDependencyTestService(), 'handle']));
    }
}

class ContainerVariadicDependencyTestDependency
{
    public int $count = 1;

    private string $secret = 'secret';
}

class ContainerVariadicDependencyTestFactory
{
    public static function many(): array
    {
        return [new ContainerVariadicDependencyTestDependency(), new ContainerVariadicDependencyTestDependency()];
    }
}

class ContainerVariadicDependencyTestService
{
    public function handle(ContainerVariadicDependencyTestDependency ...$dependencies): array
    {
        return $dependencies;
    }
}
