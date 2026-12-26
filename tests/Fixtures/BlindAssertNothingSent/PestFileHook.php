<?php

declare(strict_types = 1);

namespace App\Tests\BlindAssertNothingSent;

use Illuminate\Support\Facades\Http;

beforeEach(fn() => Http::fake());

it('is covered by the hook of the file', function(): void {
    Http::assertNothingSent();
});

describe('a group', function(): void {
    it('is covered too', function(): void {
        Http::assertNothingSent();
    });
});
