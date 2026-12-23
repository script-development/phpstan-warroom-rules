<?php

declare(strict_types = 1);

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

class StoredDateOverrideGoneException extends ValidationException
{
    public static function forDate(object $validator): self
    {
        return new self($validator);
    }

    /**
     * @param array<string, string> $messages
     */
    public static function withMessages(array $messages): static
    {
        return new static(new stdClass);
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
