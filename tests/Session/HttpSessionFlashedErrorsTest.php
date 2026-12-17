<?php

namespace MacropaySolutions\Kernel\Tests\Session;

use MacropaySolutions\Kernel\Http\RedirectResponse;
use MacropaySolutions\Kernel\Session\ArraySessionHandler;
use MacropaySolutions\Kernel\Session\Store;
use MacropaySolutions\Kernel\Support\ViewErrorBag;
use PHPUnit\Framework\TestCase;

/**
 * The session restored the flashed ViewErrorBag as __PHP_Incomplete_Class: the errors were lost after a redirect.
 */
class HttpSessionFlashedErrorsTest extends TestCase
{
    public function testFlashedErrorsSurviveTheRedirect(): void
    {
        $handler = new ArraySessionHandler(10);
        $id = \str_repeat('b', 40);

        $session = new Store('test', $handler, $id);
        $session->start();
        $redirect = new RedirectResponse('/form');
        $redirect->setSession($session);
        $redirect->withErrors(['email' => 'The email is invalid.']);
        $session->save();

        $loaded = new Store('test', $handler, $id);
        $loaded->start();
        $errors = $loaded->get('errors');

        $this->assertInstanceOf(ViewErrorBag::class, $errors);
        $this->assertSame('The email is invalid.', $errors->getBag('default')->first('email'));
    }

    public function testOtherObjectsStayIncomplete(): void
    {
        $handler = new ArraySessionHandler(10);
        $id = \str_repeat('c', 40);
        $handler->write($id, \serialize(['object' => new \ArrayObject([1])]));

        $loaded = new Store('test', $handler, $id);
        $loaded->start();

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $loaded->get('object'));
    }
}
