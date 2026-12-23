<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\DB;

final class MarkedLogTableWrites
{
    /**
     * @audit-retention-prune ISMS-0072 deletes chain rows past retention
     */
    public function prune(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
        DB::table('audit_logs')->where('id', 1)->forceDelete();
        DB::transaction(static function(): void {
            DB::table('audit_logs')->where('id', 1)->delete();
        });
    }

    /**
     * @audit-anonymisation ADR-0033
     */
    public function anonymise(): void
    {
        DB::table('audit_logs')->where('id', 1)->update(['actor' => null]);
        DB::table('audit_logs')->upsert([['id' => 1, 'actor' => null]], ['id']);
    }

    /**
     * @audit-retention-prune ISMS-0073
     */
    public function pruneThatRewrites(): void
    {
        DB::table('audit_logs')->where('id', 1)->update(['actor' => null]);
        DB::table('audit_logs')->truncate();
    }

    /**
     * @audit-anonymisation ADR-0034
     */
    public function anonymiseThatDeletes(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-retention-prune
     */
    public function pruneWithoutAKey(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-anonymisation see the erasure ADR-0033
     */
    public function anonymiseWithoutAKey(): void
    {
        DB::table('audit_logs')->where('id', 1)->update(['actor' => null]);
    }

    /**
     * @audit-retention-prune ops-0074
     */
    public function pruneWithALowerCaseKey(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-retention-prune ISMS-0075
     */
    public function markedHelper(): void {}

    public function unmarkedCaller(): void
    {
        $this->markedHelper();
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-retention-prune ADR-3garbage
     */
    public function pruneWithATrailingWord(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-retention-prune ISMS-0072!
     */
    public function pruneWithATrailingBang(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-retention-prune ISMS-0072,
     */
    public function pruneWithATrailingComma(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }

    /**
     * @audit-retention-prune ADR-
     */
    public function pruneWithAHyphenOnly(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
    }
}
