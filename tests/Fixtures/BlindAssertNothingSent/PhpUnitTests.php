<?php

declare(strict_types = 1);

namespace App\Tests\BlindAssertNothingSent;

use Deprecated;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WithoutSetUpTest extends TestCase
{
    public function testFakesNothing(): void
    {
        Http::assertNothingSent();
    }

    #[Test]
    public function marked_by_an_attribute(): void
    {
        Http::assertNothingSent();
    }

    /**
     * @test
     */
    public function marked_in_the_docblock(): void
    {
        Http::assertNothingSent();
    }

    public function test_fakes_plainly(): void
    {
        Http::fake();
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    }

    /**
     * Not a test: @testdox does not mark one.
     */
    #[Deprecated]
    public function helper(): void
    {
        Http::assertNothingSent();
    }
}

final class WithSetUpTest extends TestCase
{
    protected function setUp(): void
    {
        Http::fake();
    }

    public function testLeavesTheFakeToSetUp(): void
    {
        Http::assertNothingSent();
    }

    public function testHasPatternsSetUpSwitchesOff(): void
    {
        Http::fake(['api.example.test/*' => 1]);
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    }

    protected function other(): void
    {
        Http::fake(['api.example.test/*' => 1]);
    }
}

final class WithPatternsInSetUpTest extends TestCase
{
    protected function setUp(): void
    {
        Http::fake(['api.example.test/*' => 1]);
        Http::fake();
    }

    public function testLeavesBothFakesToSetUp(): void
    {
        Http::assertNothingSent();
    }
}
