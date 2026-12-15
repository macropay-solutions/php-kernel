<?php

namespace MacropaySolutions\Kernel\Tests\Validation;

use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\PresenceVerifierInterface;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * After a malformed value (uuid, ulid, date, date_format, json) or a too big one (max) the attribute is not
 * validated further. size and between also fail on too small values, so they do not stop it. exists and unique
 * already skip an attribute that failed before (guarded here).
 */
class StopAfterMalformedValueTest extends TestCase
{
    public function testOnlyTheFirstFailureIsReported(): void
    {
        $cases = [
            'uuid' => ['not-a-uuid', 'uuid|in:x'],
            'date' => ['not-a-date', 'date|after:2020-01-01'],
            'date_format' => ['31/12/2020', 'date_format:Y-m-d|before:2020-01-01'],
            'json' => ['{', 'json|in:x'],
            'max' => [\str_repeat('a', 300), 'string|max:255|in:x'],
        ];

        if (\class_exists(\Symfony\Component\Uid\Ulid::class)) {
            // the ulid rule needs symfony/uid, suggested by the kernel
            $cases['ulid'] = ['not-a-ulid', 'ulid|in:x'];
        }

        foreach ($cases as $rule => [$value, $rules]) {
            $validator = $this->validator(['field' => $value], ['field' => $rules]);

            $this->assertFalse($validator->passes(), $rule);
            $this->assertSame(
                [\str_replace('_', '', \ucwords($rule, '_'))],
                \array_keys($validator->failed()['field']),
                $rule
            );
        }
    }

    public function testAnInvalidUuidNeverReachesTheDatabase(): void
    {
        // PostgreSQL would throw on an invalid uuid
        $validator = $this->validator(['id' => "1' or '1'='1"], ['id' => 'uuid|exists:users,id']);
        $validator->setPresenceVerifier(new class () implements PresenceVerifierInterface {
            public function getCount(
                $collection,
                $column,
                $value,
                $excludeId = null,
                $idColumn = null,
                array $extra = []
            ) {
                throw new \LogicException('The database was queried with an invalid uuid.');
            }

            public function getMultiCount($collection, $column, array $values, array $extra = [])
            {
                throw new \LogicException('The database was queried with an invalid uuid.');
            }
        });

        $this->assertFalse($validator->passes());
        $this->assertSame(['Uuid'], \array_keys($validator->failed()['id']));
    }

    public function testSizeAndBetweenDoNotStopTheValidation(): void
    {
        $validator = $this->validator(
            ['password' => 'abc', 'code' => 'abc'],
            ['password' => 'string|between:8,64|in:x', 'code' => 'string|size:2|in:x']
        );

        $this->assertFalse($validator->passes());
        $this->assertSame(['Between', 'In'], \array_keys($validator->failed()['password']));
        $this->assertSame(['Size', 'In'], \array_keys($validator->failed()['code']));
    }

    public function testValidValuesStillGetEveryRule(): void
    {
        $validator = $this->validator(
            ['id' => '4f1c2a64-5b1e-4d3a-9a7e-1f2b3c4d5e6f', 'name' => 'abc'],
            ['id' => 'uuid|in:x', 'name' => 'string|max:255|in:x']
        );

        $this->assertFalse($validator->passes());
        $this->assertSame(['In'], \array_keys($validator->failed()['id']));
        $this->assertSame(['In'], \array_keys($validator->failed()['name']));
    }

    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
