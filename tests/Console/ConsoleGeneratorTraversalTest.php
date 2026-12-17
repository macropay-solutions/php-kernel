<?php

namespace MacropaySolutions\Kernel\Tests\Console;

use MacropaySolutions\Framework\Application;
use MacropaySolutions\Kernel\Console\GeneratorCommand;
use MacropaySolutions\Kernel\Console\OutputStyle;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class ConsoleGeneratorTraversalTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = \sys_get_temp_dir() . '/console-generator-' . \bin2hex(\random_bytes(4));
        \mkdir($this->base . '/app/sub', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->base);
        Container::setInstance(null);
        \restore_error_handler();
        \restore_exception_handler();
    }

    public static function traversalNames(): array
    {
        return [
            'slash' => ['../Escaped', '/Escaped.php'],
            'backslash' => ['..\\Escaped', '/Escaped.php'],
            'nested' => ['Sub/../../Escaped', '/Escaped.php'],
        ];
    }

    #[DataProvider('traversalNames')]
    public function testParentDirectorySegmentsAreRejected(string $name, string $escapedFile): void
    {
        $this->assertStringContainsString('must not contain ".." path segments', $this->generate($name));
        $this->assertFileDoesNotExist($this->base . $escapedFile);
        $this->assertFileDoesNotExist(\dirname($this->base) . $escapedFile);
    }

    public function testNestedNamesAreStillGenerated(): void
    {
        $this->assertStringContainsString('created successfully', $this->generate('Admin/UserController'));
        $this->assertFileExists($this->base . '/app/Admin/UserController.php');
    }

    private function generate(string $name): string
    {
        $app = new Application($this->base);
        $stub = $this->base . '/stub';
        \file_put_contents($stub, "<?php\n\nnamespace {{ namespace }};\n\nclass {{ class }}\n{\n}\n");

        $command = new class (new Filesystem(), $stub) extends GeneratorCommand {
            protected $name = 'make:console-traversal';

            protected $type = 'Thing';

            public function __construct(Filesystem $files, private string $stubPath)
            {
                parent::__construct($files);
            }

            protected function getStub()
            {
                return $this->stubPath;
            }

            protected function rootNamespace()
            {
                return 'App\\';
            }
        };
        $command->setApp($app);

        $input = new ArrayInput(['name' => $name]);
        $input->setInteractive(false);
        $output = new BufferedOutput();

        $command->run($input, new OutputStyle($input, $output));

        return $output->fetch();
    }
}
