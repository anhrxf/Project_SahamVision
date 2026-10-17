<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->string('symbol')->unique()->index();
            $table->string('name');
            $table->string('category')->index(); // idx, us_stock, crypto, commodity
            $table->string('sector')->nullable();
            $table->string('currency')->default('IDR');
            $table->double('current_price')->default(0);
            $table->double('previous_close')->default(0);
            $table->double('change_price')->default(0);
            $table->double('change_percent')->default(0);
            $table->double('day_high')->default(0);
            $table->double('day_low')->default(0);
            $table->bigInteger('volume')->default(0);
            $table->double('foreign_net_flow')->default(0); // Bandarmologi: Net Buy/Sell
            $table->double('pe_ratio')->nullable();
            $table->double('pbv_ratio')->nullable();
            $table->string('market_cap')->nullable();
            $table->integer('accuracy_rating')->default(85);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stocks');
    }
};
