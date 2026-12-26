<?php

declare(strict_types = 1);

namespace App\Tests\BlindAssertNothingSent;

use Illuminate\Support\Facades\Http;

it('fakes only after the code under test', function(): void {
    mb_strtolower('the code under test');
    Http::fake();
    Http::assertNothingSent();
});

it('fakes every host and then all, too late', function(): void {
    mb_strtolower('the code under test');
    Http::fake(['api.example.test/*' => 1]);
    Http::fake();

    // A comment is no statement.
    Http::assertNothingSent();
});

it('fakes one host too late', function(): void {
    Http::fake();
    mb_strtolower('the code under test');
    Http::fake(['api.example.test/*' => fn(): int => 1]);
    Http::assertNothingSent();
});

it('fakes with a closure of statements too late', function(): void {
    mb_strtolower('the code under test');
    Http::fake(function(): int {
        return 1;
    });
    Http::assertNothingSent();
});

it('runs its code in the condition around the assertion', function(): void {
    Http::fake();

    if (mb_strtolower('the code under test') !== '') {
        Http::assertNothingSent();
    }
});

it('runs its code in one statement with the assertion', function(): void {
    Http::fake();
    mb_strtolower('the code under test') !== '' && Http::assertNothingSent();
});

it('fakes in a block that ends before the assertion', function(bool $fakes): void {
    Http::fake();
    mb_strtolower('the code under test');

    if ($fakes) {
        Http::fake();
    }
    Http::assertNothingSent();
});

it('only writes down a fake before the assertion', function(): void {
    Http::fake();
    mb_strtolower('the code under test');
    $later = static fn() => Http::fake();
    Http::assertNothingSent();
});
