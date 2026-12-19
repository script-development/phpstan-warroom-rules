<?php

declare(strict_types = 1);

namespace App\Tests\NegatedMultiValueExpectation;

use Pest\Expectation;

function reported(Expectation $expectation, array $secrets, object $record): void
{
    $expectation->not->toContain('password', 'token');
    $expectation->not->toContain('password', 'the password is never logged');
    $expectation->not->toContainEqual(['id' => 1], ['id' => 2]);
    $expectation->not->toContain(...$secrets);
    $expectation->and($record)->not->toContain('password', 'token');
    $expectation->not()->toContain('password', 'token');
    $expectation->each->not->toContain('password', 'token');
    $expectation->not->ToContain('password', 'token');
    $expectation->not->toHaveProperties(['password', 'token']);
    $expectation->not->toHaveProperties($secrets);
    $expectation->not->toHaveProperties([...$secrets]);
    $expectation->not->toHaveProperties(...$secrets);
    $expectation->toBeArray()->not->toContain('password', 'token');
    $expectation->toBeArray()->not()->toContain('password', 'token');
    $expectation->toContain('name')
        ->not->toContain(
            'password',
            'token',
        );
    $expectation->toBeArray()->not->toContain('name')->and($record)->not->toContain('password', 'token');
}
