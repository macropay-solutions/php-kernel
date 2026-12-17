<?php

namespace MacropaySolutions\Kernel\Tests\Validation;

use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\ValidationException;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

class ValidationValidatedThrowsTest extends TestCase
{
    public function testValidatedThrowsForAMissingRequiredField(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator(['x' => 1], ['name' => 'required', 'x' => 'integer'])->validated();
    }

    public function testValidatedThrowsForAFailedArrayValue(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator(['age' => [1]], ['age' => 'required|integer'])->validated();
    }

    public function testSafeThrowsForAFailedArrayValue(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator(['email' => ['a' => 'x']], ['email' => 'required|email'])->safe();
    }

    public function testValidatedThrowsForAnErrorAddedByAnAfterHook(): void
    {
        $validator = $this->validator(['a' => 1], ['a' => 'integer'])
            ->after(static fn (Validator $validator) => $validator->errors()->add('a', 'custom'));

        $this->expectException(ValidationException::class);

        $validator->validated();
    }

    public function testValidatedReturnsValidData(): void
    {
        $this->assertSame(['a' => 1], $this->validator(['a' => 1, 'b' => 2], ['a' => 'integer'])->validated());
    }

    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
