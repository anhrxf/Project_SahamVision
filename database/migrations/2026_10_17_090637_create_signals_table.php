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
        Schema::create('signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_id')->constrained('stocks')->onDelete('cascade');
            $table->string('signal_type')->index(); // STRONG BUY, BUY, NEUTRAL, SELL, STRONG SELL
            $table->string('timeframe')->default('1D');
            $table->double('entry_price');
            $table->double('stop_loss');
            $table->double('take_profit_1');
            $table->double('take_profit_2');
            $table->double('take_profit_3');
            $table->double('risk_reward_ratio')->default(2.0);
            $table->integer('confidence_score')->default(80); // 0 - 100%
            $table->json('confluence_factors')->nullable(); // Multi-factor breakdown
            $table->string('status')->default('ACTIVE')->index(); // ACTIVE, HIT_TP1, HIT_TP2, HIT_TP3, STOPPED_OUT, EXPIRED
            $table->double('current_pnl_percent')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('signals');
    }
};
