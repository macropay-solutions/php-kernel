<?php

namespace MacropaySolutions\Kernel\Tests\Cache;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Cache\ArrayStore;
use MacropaySolutions\Kernel\Cache\CacheManager;
use MacropaySolutions\Kernel\Cache\Console\ClearCommand;
use MacropaySolutions\Kernel\Cache\Repository;
use MacropaySolutions\Kernel\Console\OutputStyle;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class CacheRedisClearCommandTagsTest extends TestCase
{
    private ?Container $previous;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    public function testClearingTagsKeepsUntaggedItems(): void
    {
        $repository = $this->runClear(['--tags' => 'tenant']);

        $this->assertSame('keep', $repository->get('untagged'));
        $this->assertNull($repository->tags(['tenant'])->get('tagged'));
        $this->assertSame('other', $repository->tags(['other'])->get('tagged'));
    }

    public function testClearingWithoutTagsFlushesTheStore(): void
    {
        $repository = $this->runClear([]);

        $this->assertNull($repository->get('untagged'));
        $this->assertNull($repository->tags(['other'])->get('tagged'));
    }

    private function runClear(array $parameters): Repository
    {
        $app = (new \ReflectionClass(CacheRedisClearCommandTagsTestApplication::class))
            ->newInstanceWithoutConstructor();
        Container::setInstance($app);
        $app->instance('events', new class {
            public function dispatch(...$arguments): void
            {
            }
        });

        $repository = new Repository(new ArrayStore());
        $repository->put('untagged', 'keep', 60);
        $repository->tags(['tenant'])->put('tagged', 'drop', 60);
        $repository->tags(['other'])->put('tagged', 'other', 60);

        $command = new CacheRedisClearCommandTagsTestCommand(new CacheRedisClearCommandTagsTestManager($repository));
        $command->setApp($app);
        $input = new ArrayInput($parameters, $command->getDefinition());
        $input->setInteractive(false);
        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, new BufferedOutput()));

        $this->assertSame(0, $command->handle());

        return $repository;
    }
}

class CacheRedisClearCommandTagsTestApplication extends Application
{
    public function environment(...$environments): mixed
    {
        return [] === $environments
            ? 'testing'
            : \in_array('testing', \is_array($environments[0]) ? $environments[0] : $environments, true);
    }
}

class CacheRedisClearCommandTagsTestManager extends CacheManager
{
    public function __construct(private Repository $repository)
    {
        parent::__construct(null);
    }

    public function store($name = null)
    {
        return $this->repository;
    }
}

class CacheRedisClearCommandTagsTestCommand extends ClearCommand
{
    public function __construct(CacheManager $cache)
    {
        parent::__construct($cache, new Filesystem());
    }

    public function flushFacades()
    {
    }
}
