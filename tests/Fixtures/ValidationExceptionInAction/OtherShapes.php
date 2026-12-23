<?php

declare(strict_types = 1);

namespace App\Actions\Account;

use Illuminate\Validation\ValidationException;

final readonly class OtherShapes
{
    public function throwsTypedValue(ValidationException $error): void
    {
        throw $error;
    }

    public function rethrows(callable $step): void
    {
        try {
            $step();
        } catch (ValidationException $e) {
            throw $e;
        }
    }

    public function throwsInClosure(object $validator): callable
    {
        return static function() use ($validator): void {
            throw new ValidationException($validator);
        };
    }

    public function buildsWithoutThrowing(): ValidationException
    {
        return ValidationException::withMessages(['email' => 'Taken.']);
    }

    public function constructsWithoutThrowing(object $validator): ValidationException
    {
        $error = new ValidationException($validator);

        return $error;
    }
}
