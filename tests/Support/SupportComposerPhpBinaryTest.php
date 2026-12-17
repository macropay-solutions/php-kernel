<?php

namespace MacropaySolutions\Kernel\Tests\Support;

use MacropaySolutions\Kernel\Filesystem\Filesystem;
use MacropaySolutions\Kernel\Support\Composer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;

class SupportComposerPhpBinaryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = \sys_get_temp_dir() . '/support-composer-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
        \file_put_contents($this->directory . '/composer.phar', '<?php exit(0);');
    }

    protected function tearDown(): void
    {
        \unlink($this->directory . '/composer.phar');
        \rmdir($this->directory);
    }

    public function testComposerPharRunsWithUnescapedPhpBinary(): void
    {
        $composer = new Composer(new Filesystem(), $this->directory);

        $this->assertSame(
            [(new PhpExecutableFinder())->find(false) ?: 'php', 'composer.phar'],
            $composer->findComposer()
        );
        $this->assertSame(0, $composer->dumpAutoloads());
    }
}
