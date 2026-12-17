<?php

namespace MacropaySolutions\Kernel\Tests\Auth;

use MacropaySolutions\Kernel\Auth\GenericUser;
use MacropaySolutions\Kernel\Auth\Passwords\PasswordBroker;
use MacropaySolutions\Kernel\Auth\Passwords\TokenRepositoryInterface;
use MacropaySolutions\Kernel\Contracts\Auth\Authenticatable;
use MacropaySolutions\Kernel\Contracts\Auth\CanResetPassword;
use MacropaySolutions\Kernel\Contracts\Auth\UserProvider;
use MacropaySolutions\Kernel\Support\Timebox;
use PHPUnit\Framework\TestCase;

class AuthPasswordBrokerTimeboxTest extends TestCase
{
    public function testUnknownUserSendResetLinkIsTimeboxed(): void
    {
        $timebox = new AuthPasswordBrokerRecordingTimebox();
        $broker = (new PasswordBroker(new AuthPasswordBrokerTokens(), new AuthPasswordBrokerUsers()))
            ->setTimebox($timebox)
            ->setTimeboxDuration(50000);

        $this->assertSame(PasswordBroker::INVALID_USER, $broker->sendResetLink(['email' => 'nobody@x']));
        $this->assertCount(1, $timebox->sleeps);
        $this->assertGreaterThan(0, $timebox->sleeps[0]);
    }

    public function testKnownUserSendResetLinkIsTimeboxed(): void
    {
        $timebox = new AuthPasswordBrokerRecordingTimebox();
        $broker = (new PasswordBroker(new AuthPasswordBrokerTokens(), new AuthPasswordBrokerUsers()))
            ->setTimebox($timebox)
            ->setTimeboxDuration(50000);

        $this->assertSame(
            PasswordBroker::RESET_LINK_SENT,
            $broker->sendResetLink(['email' => 'known@x'], static fn() => null)
        );
        $this->assertCount(1, $timebox->sleeps);
    }

    public function testFailedResetIsTimeboxed(): void
    {
        foreach (['nobody@x' => PasswordBroker::INVALID_USER, 'known@x' => PasswordBroker::INVALID_TOKEN] as $e => $s) {
            $timebox = new AuthPasswordBrokerRecordingTimebox();
            $broker = (new PasswordBroker(new AuthPasswordBrokerTokens(), new AuthPasswordBrokerUsers()))
                ->setTimebox($timebox)
                ->setTimeboxDuration(50000);

            $this->assertSame($s, $broker->reset(['email' => $e, 'token' => 'bad'], static fn() => null));
            $this->assertCount(1, $timebox->sleeps);
        }
    }

    public function testSuccessfulResetReturnsEarly(): void
    {
        $timebox = new AuthPasswordBrokerRecordingTimebox();
        $broker = (new PasswordBroker(new AuthPasswordBrokerTokens(), new AuthPasswordBrokerUsers()))
            ->setTimebox($timebox)
            ->setTimeboxDuration(50000);
        $called = false;

        $result = $broker->reset(
            ['email' => 'known@x', 'token' => 'good', 'password' => 'p'],
            static function () use (&$called): void {
                $called = true;
            }
        );

        $this->assertSame(PasswordBroker::PASSWORD_RESET, $result);
        $this->assertTrue($called);
        $this->assertSame([], $timebox->sleeps);
    }
}

class AuthPasswordBrokerRecordingTimebox extends Timebox
{
    public array $sleeps = [];

    protected function usleep(int $microseconds)
    {
        $this->sleeps[] = $microseconds;
    }
}

class AuthPasswordBrokerUser extends GenericUser implements CanResetPassword
{
    public function getEmailForPasswordReset()
    {
        return $this->email;
    }

    public function sendPasswordResetNotification($token)
    {
    }
}

class AuthPasswordBrokerUsers implements UserProvider
{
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
        return 'known@x' === ($credentials['email'] ?? null)
            ? new AuthPasswordBrokerUser(['id' => 1, 'email' => 'known@x'])
            : null;
    }

    public function validateCredentials(Authenticatable $user, array $credentials)
    {
        return false;
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false)
    {
    }
}

class AuthPasswordBrokerTokens implements TokenRepositoryInterface
{
    public function create(CanResetPassword $user)
    {
        return 'good';
    }

    public function exists(CanResetPassword $user, $token)
    {
        return 'good' === $token;
    }

    public function recentlyCreatedToken(CanResetPassword $user)
    {
        return false;
    }

    public function delete(CanResetPassword $user)
    {
    }

    public function deleteExpired()
    {
    }
}
