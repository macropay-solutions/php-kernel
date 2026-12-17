<?php

namespace MacropaySolutions\Kernel\Tests\Filesystem;

use MacropaySolutions\Kernel\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

class FilesystemReplaceKeepsPermissionsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = \sys_get_temp_dir() . '/fs-replace-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->directory);
    }

    public function testReplaceKeepsThePermissionsOfAnExistingFile(): void
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('POSIX permissions are required.');
        }

        $path = $this->directory . '/secret.env';
        \file_put_contents($path, 'old');
        \chmod($path, 0600);

        (new Filesystem())->replace($path, 'new');
        \clearstatcache();

        $this->assertSame('new', \file_get_contents($path));
        $this->assertSame('600', \sprintf('%o', \fileperms($path) & 0777));

        (new Filesystem())->replace($path, 'newer', 0640);
        \clearstatcache();

        $this->assertSame('640', \sprintf('%o', \fileperms($path) & 0777));
    }
}
