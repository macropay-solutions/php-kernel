<?php

namespace MacropaySolutions\Kernel\Tests\Feature\Security;

use MacropaySolutions\Kernel\Database\Obvious\Model;
use MacropaySolutions\Kernel\Database\Schema\Blueprint;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;

/**
 * A guarded attribute stays guarded under the other spellings that reach its mutator, also when the columns of the
 * table cannot be listed, and a model with snake attributes does not change how the other models find mutators.
 */
class GuardedAttributeSpellingsTest extends ApplicationTestCase
{
    private const SPELLINGS = ['is_admin', 'isAdmin', 'IsAdmin', 'is admin', 'IS_ADMIN'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->db()->getSchemaBuilder()->create('admins', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->boolean('is_admin')->default(false);
        });
    }

    public function test_snake_attributes_do_not_reach_a_guarded_mutator(): void
    {
        // the columns of a missing table are not cached, the ones of an existing table are
        foreach (['missing_admins', 'admins'] as $table) {
            foreach (self::SPELLINGS as $key) {
                $admin = (new SnakeGuardedAdmin())->setTable($table)->fill(['code' => 'g', $key => 1]);

                $this->assertArrayNotHasKey('is_admin', $admin->getAttributes(), $table . ' ' . $key);
            }
        }
    }

    public function test_a_snake_model_does_not_rename_the_keys_of_the_others(): void
    {
        (new SnakeGuardedAdmin())->setTable('missing_admins')->fill(['code' => 'g', 'isAdmin' => 0]);

        foreach (self::SPELLINGS as $key) {
            $admin = (new GuardedAdmin())->setTable('missing_admins')->fill(['code' => 'g', $key => 1]);

            $this->assertArrayNotHasKey('is_admin', $admin->getAttributes(), $key);
        }
    }

    public function test_the_mutators_of_fillable_attributes_still_run(): void
    {
        $this->assertSame(
            ['code' => 'G'],
            (new SnakeGuardedAdmin())->setTable('admins')->fill(['code' => 'g'])->getAttributes()
        );
    }
}

class GuardedAdmin extends Model
{
    protected string $table = 'admins';

    protected array $guarded = ['is_admin'];

    public bool $timestamps = false;

    protected static function segregatedMutatorsMap(): array
    {
        return [
            'is_admin' => function ($value): void {
                $this->attributes['is_admin'] = (int)(bool)$value;
            },
            'code' => function ($value): void {
                $this->attributes['code'] = \strtoupper((string)$value);
            },
        ];
    }
}

class SnakeGuardedAdmin extends GuardedAdmin
{
    public static bool $snakeAttributes = true;
}
