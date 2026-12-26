<?php

declare(strict_types = 1);

namespace App\Tests\NegatedMultiValueExpectation;

use Pest\Expectation;

function valueInSecondPlace(Expectation $expectation, array $arguments): void
{
    $expectation->not->toHaveKey('iban', 'the IBAN is never on the note');
    $expectation->not->toHaveProperty('iban', 'the IBAN is never on the note');
    $expectation->not->toHaveKey('status', 1);
    $expectation->not->toHaveKey('status', null);
    $expectation->not->ToHaveKey('status', 1, 'a value and an explanation');
    $expectation->not->toHaveKey('status', value: 1);
    $expectation->not->toHaveKey(message: 'an explanation', value: 1, key: 'status');
    $expectation->not->toHaveKey('status', ...$arguments);
    $expectation->toBeArray()->not->toHaveKey(
        'iban',
        'the IBAN is never on the note',
    );
    $expectation->each->not->toHaveKey('iban', 'the IBAN is never on the note');
    $expectation->not->toHaveKey(...$arguments);
    $expectation->not->toHaveProperty(...['status', 1]);
}

function noValueInSecondPlace(Expectation $expectation, Collection $collection): void
{
    $expectation->not->toHaveKey('iban');
    $expectation->not->toHaveProperty('iban');
    $expectation->not->toHaveKey('iban', message: 'the IBAN is never on the note');
    $expectation->not->toHaveProperty('iban', message: 'the IBAN is never on the note');
    $expectation->toHaveKey('status', 1);
    $expectation->toHaveProperty('status', 1);
    $collection->not->toHaveKey('iban', 'another class');
}
