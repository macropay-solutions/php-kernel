<?php

namespace MacropaySolutions\Kernel\Tests\Container;

use MacropaySolutions\Kernel\Container\BoundMethod;
use MacropaySolutions\Kernel\Container\Container;
use PHPUnit\Framework\TestCase;

class ContainerAutowiringFallbackTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $hash = BoundMethod::getHashedAutowireClass(ContainerAutowiringFallbackTestController::class);

        if (!\class_exists('MacropaySolutions\\Framework\\Autowiring\\' . $hash, false)) {
            eval(
                'namespace MacropaySolutions\\Framework\\Autowiring; class ' . $hash
                    . ' { public const MAP = [\'__construct\' => [], \'show\' => [\'dep\' => [\'c\' => \''
                    . \addslashes(ContainerAutowiringFallbackTestDependency::class) . '\'], \'id\' => []]]; }'
            );
        }
    }

    public function testACachedMethodIsResolvedFromTheCache(): void
    {
        $this->assertSame(
            'dep:7',
            (new Container())->call([new ContainerAutowiringFallbackTestController(), 'show'], ['id' => '7'])
        );
    }

    public function testAMethodMissingFromTheCachedMapIsResolvedByReflection(): void
    {
        $this->assertSame(
            'dep:7',
            (new Container())->call([new ContainerAutowiringFallbackTestController(), 'other'], ['id' => '7'])
        );
    }

    public function testNamedParametersOfAMethodMissingFromTheCachedMapKeepTheirNames(): void
    {
        $this->assertSame(
            'a=A b=B',
            (new Container())->call(
                [new ContainerAutowiringFallbackTestController(), 'named'],
                ['a' => 'A', 'b' => 'B']
            )
        );
    }

    public function testAMethodNameInAnotherCaseIsResolvedByReflection(): void
    {
        $this->assertSame(
            'dep:9',
            (new Container())->call([new ContainerAutowiringFallbackTestService(), 'HANDLE'], ['id' => '9'])
        );
    }
}

class ContainerAutowiringFallbackTestDependency
{
}

class ContainerAutowiringFallbackTestController
{
    public function show(ContainerAutowiringFallbackTestDependency $dep, string $id): string
    {
        return 'dep:' . $id;
    }

    public function other(ContainerAutowiringFallbackTestDependency $dep, string $id): string
    {
        return 'dep:' . $id;
    }

    public function named(string $b, string $a): string
    {
        return 'a=' . $a . ' b=' . $b;
    }
}

class ContainerAutowiringFallbackTestService
{
    public function handle(ContainerAutowiringFallbackTestDependency $dep, string $id): string
    {
        return 'dep:' . $id;
    }
}
