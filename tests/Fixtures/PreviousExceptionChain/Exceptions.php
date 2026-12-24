<?php

declare(strict_types = 1);

namespace App\Exceptions\PreviousChain;

use RuntimeException;
use Throwable;

final class ClientFailedException extends RuntimeException {}

final class ReorderedException extends RuntimeException
{
    public function __construct(
        public readonly int $id,
        ?Throwable $previous = null,
    ) {
        parent::__construct('failed', 0, $previous);
    }
}

final class ThreeFieldException extends RuntimeException
{
    public function __construct(string $first, string $second, string $third, ?Throwable $previous = null)
    {
        parent::__construct($first . $second . $third, 0, $previous);
    }
}

final class NotAnException
{
    public function __construct(string $message, int $code = 0, ?Throwable $previous = null) {}
}

/**
 * @no-previous-chain
 */
final class MarkedFactoryException extends RuntimeException
{
    public static function chained(Throwable $caught): self
    {
        return new self('failed', 0, $caught);
    }

    public static function clean(): self
    {
        return new self('failed');
    }
}

/**
 * @no-previous-chain
 */
final class MarkedChainingConstructorException extends RuntimeException
{
    public function __construct(Throwable $caught)
    {
        parent::__construct('failed', 0, $caught);
    }
}

/**
 * @no-previous-chain
 */
final class MarkedCleanConstructorException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('failed', previous: null);
    }
}

final class ContextException extends RuntimeException
{
    public function __construct(
        string $message,
        ?Throwable $previous = null,
        public readonly ?Throwable $context = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
