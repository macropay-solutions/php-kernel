<?php

namespace MacropaySolutions\Kernel\Tests\Console;

use MacropaySolutions\Kernel\Console\Scheduling\Event;
use MacropaySolutions\Kernel\Console\Scheduling\EventMutex;
use PHPUnit\Framework\TestCase;

class ConsoleBackgroundOutputTest extends TestCase
{
    private string $log;

    protected function setUp(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('The shell assertions are POSIX only.');
        }

        $this->log = \tempnam(\sys_get_temp_dir(), 'console-bg');
    }

    protected function tearDown(): void
    {
        @\unlink($this->log);
    }

    public function testAppendedOutputKeepsPreviousRunsInBackground(): void
    {
        \file_put_contents($this->log, "previous\n");

        $this->runInShell($this->event()->appendOutputTo($this->log)->runInBackground());

        $this->assertStringStartsWith("previous\ncurrent\nfinished-marker-line", \file_get_contents($this->log));
    }

    public function testFinishOutputIsAppendedAfterTheTaskOutput(): void
    {
        $this->runInShell($this->event()->sendOutputTo($this->log)->runInBackground());

        $this->assertStringStartsWith("current\nfinished-marker-line", \file_get_contents($this->log));
    }

    private function event(): Event
    {
        return new Event($this->createStub(EventMutex::class), 'echo current');
    }

    private function runInShell(Event $event): void
    {
        $command = \preg_replace('/\S+ \S+ schedule:finish/', 'echo finished-marker-line', $event->buildCommand());

        \shell_exec($command . ' wait');

        for ($i = 0; $i < 50 && !\str_contains((string)\file_get_contents($this->log), 'finished-marker-line'); $i++) {
            \usleep(20000);
        }

        \usleep(100000);
    }
}
