<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            $table->string('provider_symbol')->nullable()->after('symbol');
            $table->string('currency_group')->nullable()->after('category'); // Major, Minor, Exotic, Exotic-Cross, Metals
            $table->double('pip_size', 8, 4)->nullable()->after('currency_group');
            $table->index('provider_symbol');
            $table->index('currency_group');
        });
    }

    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            $table->dropIndex(['provider_symbol']);
            $table->dropIndex(['currency_group']);
            $table->dropColumn(['provider_symbol', 'currency_group', 'pip_size']);
        });
    }
};
