<?php

declare(strict_types = 1);

namespace App\Tests\NegatedMultiValueExpectation;

use Pest\Expectation;

function notReported(Expectation $expectation, array $secrets, Collection $collection, mixed $untyped, int $count): void
{
    $expectation->not->toContain('password');
    $expectation->not->toContain('password')->not->toContain('token');
    $expectation->toContain('password', 'token');
    $expectation->toContainEqual(['id' => 1], ['id' => 2]);
    $expectation->each->not->toContain('password');
    $expectation->each->toContain('password', 'token');
    $expectation->not->toHaveKeys(['password', 'token']);
    $expectation->not->toHaveProperties(['password'], 'the password is never exposed');
    $expectation->not->toHaveProperties([]);
    $expectation->toHaveProperties(['password', 'token']);
    $expectation->not->toContain;
    $method = 'toContain';
    $expectation->not->{$method}('password', 'token');
    $collection->toContain('password', 'token');
    $expectation->toBeArray()->not->toContain('password');
    $collection->not->toContain('password', 'token');
    $collection->missing()->not->toContain('password', 'token');
    $untyped->not->toContain('password', 'token');
    $untyped->toBeArray()->not->toContain('password', 'token');
    $count->not->toContain('password', 'token');
    $property = 'not';
    $expectation->toBeArray()->{$property}->toContain('password', 'token');
    $expectation->toBeArray()->each->toContain('password', 'token');
}

final class Collection
{
    public self $not;

    public function toContain(string ...$values): self
    {
        return $this;
    }
}
