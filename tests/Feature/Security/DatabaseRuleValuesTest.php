<?php

namespace MacropaySolutions\Kernel\Tests\Feature\Security;

use MacropaySolutions\Kernel\Contracts\Validation\Factory;
use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Schema\Blueprint;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use MacropaySolutions\Kernel\Validation\DatabasePresenceVerifier;
use MacropaySolutions\Kernel\Validation\Rule;

/**
 * A scope value of "NULL", "NOT_NULL" or "!..." is compared as a literal, whereNot() excludes the value,
 * numbers and booleans are compared as strings and guarded attributes stay guarded under other spellings.
 */
class DatabaseRuleValuesTest extends ApplicationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->db()->getSchemaBuilder()->create('invites', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('tenant')->nullable();
            $table->boolean('is_admin')->default(false);
        });
        $this->db()->table('invites')->insert([
            ['code' => 'alpha', 'tenant' => null],
            ['code' => 'beta', 'tenant' => 'acme'],
        ]);
    }

    public function test_scope_values_that_look_like_predicates_are_literals(): void
    {
        foreach (['NULL', 'NOT_NULL', '!acme'] as $tenant) {
            $rule = ['code' => [Rule::exists('invites', 'code')->where('tenant', $tenant)]];

            $this->assertFalse($this->passes(['code' => 'alpha'], $rule), $tenant);
            $this->assertFalse($this->passes(['code' => 'beta'], $rule), $tenant);
        }

        $this->assertTrue($this->passes(
            ['code' => 'beta'],
            ['code' => [Rule::exists('invites', 'code')->where('tenant', 'acme')]]
        ));
    }

    public function test_where_not_null_and_not_null_still_work(): void
    {
        $this->assertFalse($this->passes(
            ['code' => 'beta'],
            ['code' => [Rule::exists('invites', 'code')->whereNot('tenant', 'acme')]]
        ));
        $this->assertTrue($this->passes(
            ['code' => 'alpha'],
            ['code' => [Rule::exists('invites', 'code')->whereNull('tenant')]]
        ));
        $this->assertTrue($this->passes(
            ['code' => 'beta'],
            ['code' => [Rule::exists('invites', 'code')->whereNotNull('tenant')]]
        ));
        $this->assertSame(
            'exists:invites,code,tenant,"!acme",tenant,"NULL",tenant,"NOT_NULL"',
            (string)Rule::exists('invites', 'code')->whereNot('tenant', 'acme')->whereNull('tenant')
                ->whereNotNull('tenant')
        );
    }

    public function test_numbers_and_booleans_are_compared_as_strings(): void
    {
        $this->assertSame('0', DatabasePresenceVerifier::prepareValue(0));
        $this->assertSame('0', DatabasePresenceVerifier::prepareValue(false));
        $this->assertSame('1', DatabasePresenceVerifier::prepareValue(true));
        $this->assertSame('x', DatabasePresenceVerifier::prepareValue('x'));
        $this->assertSame('1.5', DatabasePresenceVerifier::prepareValue(1.5));
        $this->assertSame('0', DatabasePresenceVerifier::prepareValue(0.0));
        $this->assertNan(DatabasePresenceVerifier::prepareValue(\NAN));

        foreach ([0, 0.0, false] as $value) {
            $this->assertFalse($this->passes(['code' => $value], ['code' => 'required|exists:invites,code']));
            $this->assertFalse($this->passes(['code' => $value], ['code' => [Rule::exists('invites', 'code')]]));
        }
    }

    public function test_a_guarded_attribute_stays_guarded_under_other_spellings(): void
    {
        foreach (['isAdmin', 'IsAdmin', 'is-admin', 'is admin', 'IS_ADMIN'] as $key) {
            $invite = (new GuardedInvite())->fill(['code' => 'gamma', $key => 1]);

            $this->assertFalse($invite->getAttributes()['is_admin'] ?? false, $key);
        }
    }

    private function passes(array $data, array $rules): bool
    {
        return $this->app->make(Factory::class)->make($data, $rules)->passes();
    }
}

class GuardedInvite extends Model
{
    protected string $table = 'invites';

    protected array $guarded = ['is_admin'];

    public bool $timestamps = false;

    protected static function segregatedMutatorsMap(): array
    {
        return [
            'is_admin' => function ($value): void {
                $this->attributes['is_admin'] = (int)(bool)$value;
            },
        ];
    }
}
