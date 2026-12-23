<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\DB;

final class WritesRegularTable
{
    public function maintain(): void
    {
        DB::table('users')->where('id', 1)->delete();
        DB::table('users')->where('id', 1)->update(['name' => 'renamed']);
        DB::table('users')->upsert([['id' => 1, 'name' => 'renamed']], ['id']);
        DB::table('users')->where('id', 1)->forceDelete();
    }
}
