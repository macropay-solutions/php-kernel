<?php

namespace MacropaySolutions\Kernel\Tests\Queue;

use MacropaySolutions\Kernel\Console\Parser;
use MacropaySolutions\Kernel\Queue\Console\WorkCommand;
use MacropaySolutions\Kernel\Queue\Listener;
use MacropaySolutions\Kernel\Queue\ListenerOptions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputDefinition;

class QueueListenWorkerOptionsTest extends TestCase
{
    public function testTheWorkerAcceptsEveryOptionThatTheListenerPasses(): void
    {
        $listener = new class ('/tmp') extends Listener {
            public function command(): array
            {
                return $this->createCommand('redis', 'default', new ListenerOptions(memory: 256));
            }
        };
        $argv = \array_values($listener->command());
        [, $arguments, $options] = Parser::parse(
            (new \ReflectionProperty(WorkCommand::class, 'signature'))->getDefaultValue()
        );

        $input = new ArgvInput(\array_slice($argv, 2), new InputDefinition(\array_merge($arguments, $options)));

        $this->assertSame('redis', $input->getArgument('connection'));
        $this->assertSame('default', $input->getOption('queue'));
    }
}
