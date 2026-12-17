<?php

namespace MacropaySolutions\Kernel\Tests\Auth;

use MacropaySolutions\Kernel\Auth\Access\Gate;
use MacropaySolutions\Kernel\Container\Container;
use PHPUnit\Framework\TestCase;

class AuthGatePolicyGuestTest extends TestCase
{
    public function testGuestPolicyMethodsAreEvaluatedWithoutError(): void
    {
        $gate = new Gate(new Container(), static fn() => null);
        $gate->policy(AuthGatePolicyGuestPost::class, AuthGatePolicyGuestPostPolicy::class);

        $this->assertTrue($gate->allows('view', new AuthGatePolicyGuestPost()));
        $this->assertFalse($gate->allows('edit', new AuthGatePolicyGuestPost()));
    }

    public function testGuestPolicyBeforeIsEvaluatedWithoutError(): void
    {
        $gate = new Gate(new Container(), static fn() => null);
        $gate->policy(AuthGatePolicyGuestPost::class, AuthGatePolicyGuestBeforePolicy::class);

        $this->assertTrue($gate->allows('edit', new AuthGatePolicyGuestPost()));
    }
}

class AuthGatePolicyGuestPost
{
}

class AuthGatePolicyGuestPostPolicy
{
    public function view(?object $user, AuthGatePolicyGuestPost $post): bool
    {
        return true;
    }

    public function edit(object $user, AuthGatePolicyGuestPost $post): bool
    {
        return true;
    }
}

class AuthGatePolicyGuestBeforePolicy
{
    public function before(?object $user, string $ability): ?bool
    {
        return 'edit' === $ability ? true : null;
    }

    public function edit(object $user, AuthGatePolicyGuestPost $post): bool
    {
        return false;
    }
}
