<?php

declare(strict_types = 1);

namespace App\Tests\BlindAssertNothingSent;

use Illuminate\Support\Facades\Http;
use Throwable;

it('fakes only in an if', function(mixed $case): void {
    if ($case) {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in an elseif', function(mixed $case): void {
    if ($case) {
        mb_strtolower('a');
    } elseif ($case === null) {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in an else', function(mixed $case): void {
    if ($case) {
        mb_strtolower('a');
    } else {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a switch', function(mixed $case): void {
    switch ($case) {
        case 1:
            Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a catch', function(mixed $case): void {
    try {
        mb_strtolower('a');
    } catch (Throwable) {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a foreach', function(mixed $case): void {
    foreach ($case as $one) {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a for', function(mixed $case): void {
    for ($i = 0; $i < $case; $i++) {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a while', function(mixed $case): void {
    while ($case) {
        Http::fake();
    }

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a ternary', function(mixed $case): void {
    $case ? Http::fake() : null;

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in a match', function(mixed $case): void {
    match ($case) {
        1 => Http::fake(),
        default => null,
    };

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in an and', function(mixed $case): void {
    $case && Http::fake();

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes only in an or', function(mixed $case): void {
    $case || Http::fake();

    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes in the other branch', function(bool $case): void {
    if ($case) {
        Http::fake();
    } else {
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    }
});
