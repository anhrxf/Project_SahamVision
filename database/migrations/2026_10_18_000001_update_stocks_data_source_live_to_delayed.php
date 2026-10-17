<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('stocks')
            ->where('data_source', 'live')
            ->update(['data_source' => 'delayed']);
    }

    public function down(): void
    {
        DB::table('stocks')
            ->where('data_source', 'delayed')
            ->update(['data_source' => 'live']);
    }
};
