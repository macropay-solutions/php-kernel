<?php

namespace MacropaySolutions\Kernel\Tests\Validation;

use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Database\Capsule\Manager as Capsule;
use MacropaySolutions\Kernel\Database\Connection;
use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\DatabasePresenceVerifier;
use MacropaySolutions\Kernel\Validation\Rule;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

class ValidationQueryRuleObjectTest extends TestCase
{
    private ?Container $previous = null;
    private Container $container;
    private Connection $db;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $this->container = new Container();
        Container::setInstance($this->container);

        $capsule = new Capsule($this->container);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->container->instance('db', $capsule->getDatabaseManager());

        $this->db = $capsule->getConnection();
        $this->db->statement('create table users (id integer primary key, email text, deleted_at text)');
        $this->db->table('users')->insert(['id' => 1, 'email' => 'a@example.com']);
        $this->db->table('users')->insert(['id' => 2, 'email' => 'b@example.com', 'deleted_at' => '2020-01-01']);
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    public function testExistsChecksEveryElementOfAnArray(): void
    {
        $this->assertFalse($this->validator(['uid' => [1, 999]], ['uid' => [Rule::exists('users', 'id')]])->passes());
        $this->assertFalse(
            $this->validator(
                ['uid' => [1, 2]],
                ['uid' => [Rule::exists('users', 'id')->whereNull('deleted_at')]]
            )->passes()
        );
        $this->assertFalse($this->validator(['uid' => [[1], 999]], ['uid' => [Rule::exists('users', 'id')]])->passes());
        $this->assertTrue($this->validator(['uid' => [1, 2, '1']], ['uid' => [Rule::exists('users', 'id')]])->passes());
        $this->assertTrue($this->validator(['uid' => 1], ['uid' => [Rule::exists('users', 'id')]])->passes());
    }

    public function testAnArrayIsNeverBoundAsARawValue(): void
    {
        $this->db->enableQueryLog();

        foreach ([[0], [false]] as $value) {
            $this->validator(['email' => $value], ['email' => [Rule::exists('users', 'email')]])->passes();
            $this->validator(['email' => $value], ['email' => [Rule::unique('users', 'email')]])->passes();
        }

        foreach ($this->db->getQueryLog() as $query) {
            foreach ($query['bindings'] as $binding) {
                $this->assertIsString($binding);
            }
        }

        $this->assertFalse(
            $this->validator(['email' => ['a@example.com']], ['email' => [Rule::unique('users', 'email')]])->passes()
        );
        $this->assertTrue(
            $this->validator(['email' => ['c@example.com']], ['email' => [Rule::unique('users', 'email')]])->passes()
        );
    }

    public function testOptionalAndNullableFieldsAreNotQueried(): void
    {
        $this->assertTrue($this->validator([], ['email' => ['sometimes', Rule::exists('users', 'email')]])->passes());
        $this->assertTrue($this->validator([], ['email' => [Rule::exists('users', 'email')]])->passes());
        $this->assertTrue(
            $this->validator(['email' => null], ['email' => ['nullable', Rule::exists('users', 'email')]])->passes()
        );
        $this->assertFalse(
            $this->validator(['email' => 'x@example.com'], ['email' => ['sometimes', Rule::exists('users', 'email')]])
                ->passes()
        );
    }

    public function testWildcardAttributesUseTheLastSegmentAsTheColumn(): void
    {
        $rules = ['items.*.id' => [Rule::exists('users')]];

        $this->assertTrue($this->validator(['items' => [['id' => 1]]], $rules)->passes());
        $this->assertFalse($this->validator(['items' => [['id' => 1], ['id' => 999]]], $rules)->passes());
    }

    private function validator(array $data, array $rules): Validator
    {
        $validator = new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
        $validator->setPresenceVerifier(new DatabasePresenceVerifier($this->container->make('db')));

        return $validator;
    }
}
