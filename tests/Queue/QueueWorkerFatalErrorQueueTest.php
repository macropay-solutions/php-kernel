<?php

namespace MacropaySolutions\Kernel\Tests\Queue;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;

class QueueWorkerFatalErrorQueueTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        if (!\function_exists('proc_open') || !\function_exists('popen') || '\\' === DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('proc_open and popen on a POSIX system are required.');
        }

        $this->dir = \sys_get_temp_dir() . '/queue-fatal-' . \bin2hex(\random_bytes(6));
        \mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (\glob($this->dir . '/*') ?: [] as $file) {
            \unlink($file);
        }

        \rmdir($this->dir);
    }

    public function testTheFailJobCommandGetsTheQueueOfTheJobNotTheListOfTheWorker(): void
    {
        \file_put_contents(
            $this->dir . '/run',
            '<?php file_put_contents(__DIR__ . "/argv.tmp", json_encode($argv));'
            . ' rename(__DIR__ . "/argv.tmp", __DIR__ . "/argv.json");'
        );
        \file_put_contents($this->dir . '/child.php', $this->childScript());

        $process = \proc_open(
            [(string)(new PhpExecutableFinder())->find(false), 'child.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->dir
        );
        \stream_get_contents($pipes[1]);
        \stream_get_contents($pipes[2]);
        \proc_close($process);

        for ($i = 0; $i < 100 && !\is_file($this->dir . '/argv.json'); $i++) {
            \usleep(50000);
        }

        $argv = \json_decode((string)@\file_get_contents($this->dir . '/argv.json'), true);

        $this->assertIsArray($argv);
        $this->assertSame('queue:fail-job', $argv[1]);
        $this->assertContains('--queue=low', $argv);
        $this->assertNotContains('--queue=high,low', $argv);
    }

    private function childScript(): string
    {
        $autoload = \var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true);

        return <<<PHP
<?php
require {$autoload};

use MacropaySolutions\Kernel\Cache\ArrayStore;
use MacropaySolutions\Kernel\Cache\Repository as Cache;
use MacropaySolutions\Kernel\Config\Repository;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Queue\Jobs\Job;
use MacropaySolutions\Kernel\Queue\Worker;
use MacropaySolutions\Kernel\Queue\WorkerOptions;

\$container = new Container();
\$container->instance('config', new Repository([]));
Container::setInstance(\$container);

\$job = new class (\$container) extends Job implements \MacropaySolutions\Kernel\Contracts\Queue\Job {
    public function __construct(\$container)
    {
        \$this->container = \$container;
        \$this->queue = 'low';
        \$this->connectionName = 'redis';
    }

    public function getJobId()
    {
        return '1';
    }

    public function getRawBody()
    {
        return '{"uuid":"u1","job":"X@y","data":[]}';
    }

    public function attempts()
    {
        return 1;
    }
};

\$worker = (new \ReflectionClass(Worker::class))->newInstanceWithoutConstructor();
\$worker->setCache(new Cache(new ArrayStore()));
(new \ReflectionMethod(Worker::class, 'registerPhpErrorCallback'))
    ->invoke(\$worker, new WorkerOptions(), 'high,low', 'redis');
(new \ReflectionMethod(Worker::class, 'snapshotJobInCaseOfPhpError'))->invoke(\$worker, \$job);
\ini_set('memory_limit', '32M');
\$blocks = [];

while (true) {
    \$blocks[] = \str_repeat('x', 1048576);
}
PHP;
    }
}
