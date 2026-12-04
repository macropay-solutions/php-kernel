<?php

namespace MacropaySolutions\Kernel\Tests\Auth;

use MacropaySolutions\Kernel\Auth\TokenGuard;
use MacropaySolutions\Kernel\Contracts\Auth\Authenticatable;
use MacropaySolutions\Kernel\Contracts\Auth\UserProvider;
use MacropaySolutions\Kernel\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * validate() looks a hashed token up hashed, like user() does.
 */
class TokenGuardHashedValidateTest extends TestCase
{
    public function testValidateHashesTheTokenWhenHashingIsEnabled(): void
    {
        $provider = new class implements UserProvider {
            public array $credentials = [];

            public function retrieveById($identifier)
            {
                return null;
            }

            public function retrieveByToken($identifier, $token)
            {
                return null;
            }

            public function updateRememberToken(Authenticatable $user, $token)
            {
            }

            public function retrieveByCredentials(array $credentials)
            {
                $this->credentials = $credentials;

                return null;
            }

            public function validateCredentials(Authenticatable $user, array $credentials)
            {
                return false;
            }

            public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false)
            {
            }
        };

        (new TokenGuard($provider, new Request(), 'api_token', 'api_token', true))->validate(['api_token' => 'abc']);
        $this->assertSame(['api_token' => \hash('sha256', 'abc')], $provider->credentials);

        (new TokenGuard($provider, new Request(), 'api_token', 'api_token'))->validate(['api_token' => 'abc']);
        $this->assertSame(['api_token' => 'abc'], $provider->credentials);

        $this->assertFalse(
            (new TokenGuard($provider, new Request(), 'api_token', 'api_token'))->validate(['api_token' => ['abc']])
        );
    }
}
