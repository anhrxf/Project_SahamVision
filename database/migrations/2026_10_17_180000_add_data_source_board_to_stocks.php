<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            // 'verified' = data nyata, 'estimate' = estimasi berdasar IHSG,
            // 'simulated' = simulasi deterministik
            $table->string('data_source')->default('simulated')->after('is_active');
            $table->string('board')->nullable()->after('data_source');      // Utama / Pengembangan
            $table->date('listing_date')->nullable()->after('board');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            $table->dropColumn(['data_source', 'board', 'listing_date']);
            $table->dropIndex(['name']);
        });
    }
};
