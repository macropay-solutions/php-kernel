<?php

namespace MacropaySolutions\Kernel\Tests\Http;

use MacropaySolutions\Kernel\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * An array sent where enum() or date() expect a scalar threw a TypeError (500) instead of returning null.
 */
class HttpSessionInputTypesTest extends TestCase
{
    public function testEnumOfAnArrayIsNull(): void
    {
        $request = Request::create('/?status[]=a', 'GET');

        $this->assertNull($request->enum('status', HttpSessionInputTypesStatus::class));
        $this->assertSame(
            HttpSessionInputTypesStatus::Active,
            Request::create('/?status=a', 'GET')->enum('status', HttpSessionInputTypesStatus::class)
        );
    }

    public function testDateOfAnArrayIsNull(): void
    {
        $request = Request::create('/?at[]=2026-01-01', 'GET');

        $this->assertNull($request->date('at'));
        $this->assertNull($request->date('at', 'Y-m-d'));
        $this->assertSame(
            '2026-01-02',
            Request::create('/?at=2026-01-02', 'GET')->date('at', 'Y-m-d')->format('Y-m-d')
        );
    }

    public function testTheBearerSchemeIsCaseInsensitive(): void
    {
        foreach (['Bearer abc', 'bearer abc', 'BEARER abc'] as $header) {
            $request = Request::create('/', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => $header]);

            $this->assertSame('abc', $request->bearerToken(), $header);
        }
    }
}

enum HttpSessionInputTypesStatus: string
{
    case Active = 'a';
}
