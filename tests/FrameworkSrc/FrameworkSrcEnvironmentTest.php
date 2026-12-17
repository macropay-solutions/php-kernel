<?php

namespace MacropaySolutions\Kernel\Tests\FrameworkSrc;

use MacropaySolutions\Framework\Application;
use PHPUnit\Framework\TestCase;

class FrameworkSrcEnvironmentTest extends TestCase
{
    private string $directory;
    private string $cwd;

    protected function setUp(): void
    {
        $this->cwd = (string)\getcwd();
        $this->directory = \sys_get_temp_dir() . '/framework-src-env-' . \bin2hex(\random_bytes(4));
        \mkdir($this->directory);
        \file_put_contents($this->directory . '/.env', 'FRAMEWORK_SRC_ENV_TEST=loaded');
        \chdir($this->directory);
    }

    protected function tearDown(): void
    {
        \chdir($this->cwd);
        \unlink($this->directory . '/.env');
        \rmdir($this->directory);
        \restore_error_handler();
        \restore_exception_handler();

        parent::tearDown();
    }

    public function testEnvironmentFileOfTheDefaultBasePathIsLoaded(): void
    {
        $app = new Application();

        $this->assertSame($this->directory, $app->basePath());
        $this->assertSame('loaded', \env('FRAMEWORK_SRC_ENV_TEST'));
    }
}
