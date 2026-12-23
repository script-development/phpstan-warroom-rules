<?php

declare(strict_types = 1);

use App\Models\AuditLog;

final class MarkedAuditLogWrites
{
    /**
     * @audit-retention-prune UBL-0200
     */
    public function prune(AuditLog $log): void
    {
        $log->delete();
        $log->forceDelete();
        $log->forceDeleteQuietly();
        AuditLog::destroy([1]);
        AuditLog::forceDestroy([1]);
    }

    /**
     * @audit-anonymisation ADR-0035
     */
    public function anonymise(AuditLog $log): void
    {
        $log->update(['actor' => null]);
    }

    /**
     * @audit-anonymisation ADR-0036
     */
    public function anonymiseThatDeletes(AuditLog $log): void
    {
        $log->delete();
    }

    /**
     * @audit-retention-prune pending
     */
    public function pruneWithoutAKey(AuditLog $log): void
    {
        $log->delete();
    }
}
