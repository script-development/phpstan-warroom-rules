<?php

declare(strict_types = 1);

namespace App\Tests\BlindAssertNothingSent;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

describe('a group with a hook', function(): void {
    beforeEach(function(): void {
        Http::fake(['api.example.test/*' => 1]);
        Http::fake();
    });

    it('leaves the fake to the hook', function(): void {
        Http::assertNothingSent();
    });

    describe('a group within', function(): void {
        test('is covered by the outer hook', fn() => Http::assertNothingSent());
    });
});

it('fakes plainly', function(): void {
    Http::fake();
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes plainly after its patterns', function(): void {
    Http::preventStrayRequests();
    Http::fake(['api.example.test/*' => 1]);
    Http::fake();
    mb_strtolower('the code under test');
    Http::assertNothingSent();
    Http::fake(['later.example.test/*' => 1]);
});

it('fakes every url by name', function(): void {
    Http::fake(['api.example.test/*' => 1, '*' => 2]);
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes with null', function(): void {
    Http::fake(null);
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('asserts on another facade', function(): void {
    Mail::assertNothingSent();
    $method = 'assertNothingSent';
    Http::$method();
    Http::assertSentCount(0);
    $assertion = Http::assertNothingSent(...);
});

function assertQuiet(): void
{
    Http::assertNothingSent();
}

afterEach(function(): void {
    Http::assertNothingSent();
});

$name = 'it';
$name('is called through a variable', function(): void {
    Http::assertNothingSent();
});
$it = it(...);

it('fakes and asserts in one inner function', function(): void {
    $run = function(): void {
        Http::fake();
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    };
    $run();
});

it('only defines a pattern after its plain fake', function(): void {
    Http::fake();
    $later = static fn() => Http::fake(['api.example.test/*' => 1]);
    Http::assertNothingSent();
});

it('fakes and asserts in one branch or loop', function(bool $sends): void {
    if ($sends) {
        mb_strtolower('another case');
    } else {
        Http::fake();
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    }

    foreach ([1, 2] as $case) {
        Http::fake();
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    }
});

it('fakes in a block that always runs', function(): void {
    try {
        Http::fake();
        mb_strtolower('the code under test');
    } finally {
        Http::assertNothingSent();
    }
});
