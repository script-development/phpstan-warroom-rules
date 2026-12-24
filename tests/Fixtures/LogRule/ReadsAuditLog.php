<?php

declare(strict_types = 1);

use App\Models\AuditLog;

final class ReadsAuditLog
{
    public function read(AuditLog $log, string $method): void
    {
        // A method outside the rule's lists is not a modification it names.
        $log->refresh();
        AuditLog::query();

        // A method name held in a variable cannot be read, so the rule does not report it.
        $log->{$method}();
        AuditLog::{$method}();
    }
}
