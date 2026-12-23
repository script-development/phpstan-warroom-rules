<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\DB;

final class WritesLogTable
{
    public function tamper(): void
    {
        DB::table('audit_logs')->where('id', 1)->delete();
        DB::table('audit_logs')->where('id', 1)->update(['actor' => 'someone else']);
        DB::table('audit_logs')->upsert([['id' => 1, 'actor' => 'someone else']], ['id']);
        DB::table('audit_logs')->where('id', 1)->forceDelete();
    }
}

DB::table('audit_logs')->where('id', 1)->delete();
