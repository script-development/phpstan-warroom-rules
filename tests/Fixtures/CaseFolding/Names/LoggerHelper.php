<?php

declare(strict_types = 1);

namespace App\Mcp\CaseFolding\Names;

use RuntimeException;

final class PlainLog
{
    public function error(string $message): void {}
}

function logger(): PlainLog
{
    return new PlainLog;
}

/**
 * The rule knows the `logger()` helper by its name, so a sink the helper's
 * logger falls under stays server-side logging whatever case it is called in.
 */
final class LowerCaseLoggerHelper
{
    public function logs(RuntimeException $e): void
    {
        LOGGER()->error($e->getMessage());
    }

    public function records(RuntimeException $e): void
    {
        (new PlainLog)->error($e->getMessage());
    }
}
