<?php

namespace MacropaySolutions\Kernel\Tests\Container;

use MacropaySolutions\Kernel\Console\DiscoverAutowiring;
use MacropaySolutions\Kernel\Container\Container;
use PHPUnit\Framework\TestCase;

class ContainerAutowiringDefaultsTest extends TestCase
{
    public function testAnObjectDefaultValueIsExportedAsALoadableConstant(): void
    {
        $details = DiscoverAutowiring::getParameterDetails(
            (new \ReflectionMethod(ContainerAutowiringDefaultsTestService::class, 'handle'))->getParameters()[0]
        );
        $file = \tempnam(\sys_get_temp_dir(), 'autowiring');
        \file_put_contents(
            $file,
            "<?php\nnamespace ContainerAutowiringDefaultsTestNs;\nclass Map\n{\n    public const MAP = "
                . \var_export(['handle' => ['store' => $details]], true) . ";\n}\necho 'loaded';\n"
        );

        try {
            $process = \proc_open(
                [\PHP_BINARY, '-r', 'require $argv[1];', $file],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            $output = \stream_get_contents($pipes[1]);
            \fclose($pipes[1]);
            \fclose($pipes[2]);
            $exitCode = \proc_close($process);
        } finally {
            \unlink($file);
        }

        $this->assertSame(0, $exitCode);
        $this->assertSame('loaded', $output);
    }

    public function testAnObjectDefaultValueIsFreshForEachCall(): void
    {
        $container = new Container();
        $service = new ContainerAutowiringDefaultsTestService();

        $first = $container->call([$service, 'handle']);
        $second = $container->call([$service, 'handle']);

        $this->assertInstanceOf(ContainerAutowiringDefaultsTestArrayStore::class, $first);
        $this->assertNotSame($first, $second);
        $this->assertSame(['x'], $second->items);
    }

    public function testAnObjectDefaultValueOfAConstructorIsFreshForEachBuild(): void
    {
        $container = new Container();

        $this->assertNotSame(
            $container->make(ContainerAutowiringDefaultsTestController::class)->store,
            $container->make(ContainerAutowiringDefaultsTestController::class)->store
        );
    }

    public function testAnEnumAndAScalarDefaultValueAreKept(): void
    {
        $this->assertSame(
            [ContainerAutowiringDefaultsTestMode::Fast, 3],
            (new Container())->call([new ContainerAutowiringDefaultsTestService(), 'mode'])
        );
    }
}

interface ContainerAutowiringDefaultsTestStore
{
}

class ContainerAutowiringDefaultsTestArrayStore implements ContainerAutowiringDefaultsTestStore
{
    public array $items = [];
}

enum ContainerAutowiringDefaultsTestMode
{
    case Fast;
}

class ContainerAutowiringDefaultsTestService
{
    public function handle(
        ContainerAutowiringDefaultsTestStore $store = new ContainerAutowiringDefaultsTestArrayStore()
    ): ContainerAutowiringDefaultsTestStore {
        $store->items[] = 'x';

        return $store;
    }

    public function mode(
        ContainerAutowiringDefaultsTestMode $mode = ContainerAutowiringDefaultsTestMode::Fast,
        int $n = 3
    ): array {
        return [$mode, $n];
    }
}

class ContainerAutowiringDefaultsTestController
{
    public function __construct(
        public ContainerAutowiringDefaultsTestStore $store = new ContainerAutowiringDefaultsTestArrayStore()
    ) {
    }
}
