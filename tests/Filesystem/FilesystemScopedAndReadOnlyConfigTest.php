<?php

namespace MacropaySolutions\Kernel\Tests\Filesystem;

use MacropaySolutions\Kernel\Filesystem\FilesystemManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FilesystemScopedAndReadOnlyConfigTest extends TestCase
{
    public function testNestedScopedDisksJoinTheirPrefixes(): void
    {
        $manager = new FilesystemManager($this->app([
            'filesystems.disks.base' => ['driver' => 'capture', 'root' => '/data'],
            'filesystems.disks.tenants' => ['driver' => 'scoped', 'disk' => 'base', 'prefix' => 'tenants/'],
            'filesystems.disks.tenant42' => ['driver' => 'scoped', 'disk' => 'tenants', 'prefix' => '/42'],
        ]));
        $manager->extend('capture', static fn($app, array $config): object => (object)$config);

        $this->assertSame('tenants/', $manager->disk('tenants')->prefix);
        $this->assertSame(
            'tenants/42',
            $manager->disk('tenant42')->prefix
        );
    }

    public static function readOnlyValues(): array
    {
        return [
            [true, true],
            ['1', true],
            ['true', true],
            [1, true],
            ['on', true],
            [false, false],
            ['0', false],
            ['false', false],
            [null, false],
            ['', false],
        ];
    }

    #[DataProvider('readOnlyValues')]
    public function testReadOnlyAcceptsTruthyConfigValues(mixed $value, bool $expected): void
    {
        $manager = new FilesystemManager($this->app([]));
        $isReadOnly = new \ReflectionMethod($manager, 'isReadOnly');

        $this->assertSame($expected, $isReadOnly->invoke($manager, ['read-only' => $value]));
    }

    private function app(array $config): object
    {
        return new class ($config) {
            public function __construct(private array $config)
            {
            }

            public function make(string $abstract): object
            {
                return new class ($this->config) {
                    public function __construct(private array $config)
                    {
                    }

                    public function get(string $key): mixed
                    {
                        return $this->config[$key] ?? null;
                    }
                };
            }
        };
    }
}
