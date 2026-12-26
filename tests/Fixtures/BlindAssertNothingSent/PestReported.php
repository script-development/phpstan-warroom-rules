<?php

declare(strict_types = 1);

namespace App\Tests\BlindAssertNothingSent;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Http as Client;

it('fakes nothing', function(): void {
    Http::assertNothingSent();
});

test('prevents stray requests only', function(): void {
    Http::preventStrayRequests();
    Http::assertNothingSent();
});

it('fakes one host', function(): void {
    Http::fake(['api.example.test/*' => 1]);
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('fakes with a closure', function(): void {
    Http::fake(fn(): ?int => null);
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('names the client otherwise, as an arrow function', fn() => Client::AssertNothingSent());

it('fakes only after the assertion', function(): void {
    Http::assertNothingSent();
    Http::fake();
});

it('puts the plain fake first', function(): void {
    Http::fake();
    Http::fake(['api.example.test/*' => 1]);
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

it('reports a test with a dataset too', function(): void {
    Http::assertNothingSent();
})->with([1, 2]);

it('fakes through a reference to the method', function(): void {
    $fake = Http::fake(...);
    Http::assertNothingSent();
});

it('fakes a list that is spread or named', function(array $fakes): void {
    Http::fake(OTHER);
    Http::fake(['x' => 1, ...$fakes]);
    Http::fake([$fakes]);
    mb_strtolower('the code under test');
    Http::assertNothingSent();
});

describe('a group with a hook', function(): void {
    beforeEach(function(): void {
        Http::fake();
    });

    it('has patterns of its own, which the hook switches off', function(): void {
        Http::fake(['api.example.test/*' => 1]);
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    });

    it('puts a second plain fake after them, too late', function(): void {
        Http::fake(['api.example.test/*' => 1]);
        Http::fake();
        mb_strtolower('the code under test');
        Http::assertNothingSent();
    });
});

it('stands outside the group whose hook fakes', function(): void {
    Http::assertNothingSent();
});

describe('an outer group', function(): void {
    beforeEach(function(): void {
        Http::fake();
    });

    describe('an inner group whose hook has a pattern', function(): void {
        beforeEach(function(): void {
            Http::fake(['api.example.test/*' => 1]);
        });

        it('gets both hooks, the plain one first', function(): void {
            Http::assertNothingSent();
        });
    });
});

describe('a group without a hook of its own', function(): void {
    describe('an inner group that fakes', function(): void {
        beforeEach(function(): void {
            Http::fake();
        });
    });

    it('does not get the hook of the inner group', function(): void {
        Http::assertNothingSent();
    });
});

it('only defines a fake, as an arrow function', function(): void {
    $later = static fn() => Http::fake();
    Http::assertNothingSent();
});

it('only defines a fake, as a closure or a method', function(): void {
    $later = function(): void {
        Http::fake();
    };
    $object = new class {
        public function fake(): void
        {
            Http::fake();
        }
    };
    Http::assertNothingSent();
});

describe('a group whose hook only defines a fake', function(): void {
    beforeEach(function(): void {
        $this->later = fn() => Http::fake();
    });

    it('gets no fake from it', function(): void {
        Http::assertNothingSent();
    });
});
