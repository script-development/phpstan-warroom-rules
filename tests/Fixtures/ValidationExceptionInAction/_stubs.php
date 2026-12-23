<?php

declare(strict_types = 1);

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;
use RuntimeException;

class StoredDateOverrideGoneException extends ValidationException
{
    public static function forDate(object $validator): self
    {
        return new self($validator);
    }
}

final class InvitationRefusedException extends RuntimeException {}

final class FieldMessages
{
    /**
     * @param array<string, string> $messages
     */
    public static function withMessages(array $messages): self
    {
        return new self;
    }
}
