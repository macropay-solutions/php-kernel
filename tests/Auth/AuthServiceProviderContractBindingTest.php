<?php

namespace MacropaySolutions\Kernel\Tests\Auth;

use MacropaySolutions\Kernel\Auth\AuthServiceProvider;
use MacropaySolutions\Kernel\Auth\GenericUser;
use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Contracts\Auth\Authenticatable;
use PHPUnit\Framework\TestCase;

class AuthServiceProviderContractBindingTest extends TestCase
{
    public function testAuthenticatableContractResolvesTheCurrentUser(): void
    {
        $user = new GenericUser(['id' => 5]);
        $container = new Container();
        $container->instance('auth', new class ($user) {
            public function __construct(private GenericUser $user)
            {
            }

            public function userResolver(): \Closure
            {
                return fn() => $this->user;
            }
        });

        (new \ReflectionMethod(AuthServiceProvider::class, 'registerUserResolver'))
            ->invoke(new AuthServiceProvider($container));

        $this->assertSame($user, $container->make(Authenticatable::class));
    }
}
