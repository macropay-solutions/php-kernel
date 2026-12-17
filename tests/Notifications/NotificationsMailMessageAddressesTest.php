<?php

namespace MacropaySolutions\Kernel\Tests\Notifications;

use MacropaySolutions\Kernel\Notifications\Messages\MailMessage;
use PHPUnit\Framework\TestCase;

class NotificationsMailMessageAddressesTest extends TestCase
{
    public function testArraysOfAddressesAreAppended(): void
    {
        $message = (new MailMessage())
            ->bcc('audit@corp.example')
            ->bcc(['legal@corp.example', 'Ceo' => 'ceo@corp.example'])
            ->cc(['a@corp.example'])
            ->cc(['b@corp.example'])
            ->replyTo('r1@corp.example', 'R1')
            ->replyTo(['r2@corp.example']);

        $this->assertSame(
            [['audit@corp.example', null], ['legal@corp.example', null], ['ceo@corp.example', 'Ceo']],
            $message->bcc
        );
        $this->assertSame([['a@corp.example', null], ['b@corp.example', null]], $message->cc);
        $this->assertSame([['r1@corp.example', 'R1'], ['r2@corp.example', null]], $message->replyTo);
    }
}
