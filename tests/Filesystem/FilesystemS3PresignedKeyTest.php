<?php

namespace MacropaySolutions\Kernel\Tests\Filesystem;

use MacropaySolutions\Kernel\Filesystem\AwsS3V3Adapter;
use PHPUnit\Framework\TestCase;

class FilesystemS3PresignedKeyTest extends TestCase
{
    public function testOptionsCannotReplaceTheSignedBucketOrKey(): void
    {
        $client = new class () {
            public array $commands = [];

            public function getCommand(string $name, array $arguments): array
            {
                return $this->commands[] = [$name, $arguments];
            }

            public function createPresignedRequest(array $command, $expiration, array $options): object
            {
                return new class ($command[1]) {
                    public function __construct(private array $arguments)
                    {
                    }

                    public function getUri(): string
                    {
                        return 'https://s3.test/' . $this->arguments['Bucket'] . '/' . $this->arguments['Key'];
                    }

                    public function getHeaders(): array
                    {
                        return [];
                    }
                };
            }
        };
        $prefixer = new class () {
            public function prefixPath(string $path): string
            {
                return 'users/7/' . $path;
            }
        };

        $adapter = (new \ReflectionClass(AwsS3V3Adapter::class))->newInstanceWithoutConstructor();
        $set = static function (string $property, mixed $value) use ($adapter): void {
            (new \ReflectionProperty($adapter, $property))->setValue($adapter, $value);
        };
        $set('client', $client);
        $set('prefixer', $prefixer);
        $set('config', ['bucket' => 'public-bucket']);

        $options = ['Bucket' => 'private-bucket', 'Key' => 'admin/keys.txt', 'ResponseContentType' => 'text/plain'];

        $this->assertSame(
            'https://s3.test/public-bucket/users/7/a.txt',
            $adapter->temporaryUrl('a.txt', new \DateTimeImmutable('+5 minutes'), $options)
        );
        $this->assertSame(
            'https://s3.test/public-bucket/users/7/b.txt',
            $adapter->temporaryUploadUrl('b.txt', new \DateTimeImmutable('+5 minutes'), $options)['url']
        );
        $this->assertSame('text/plain', $client->commands[0][1]['ResponseContentType']);
    }
}
