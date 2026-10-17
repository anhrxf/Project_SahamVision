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
        Schema::create('backtest_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_id')->constrained('stocks')->onDelete('cascade');
            $table->string('strategy_name');
            $table->string('timeframe')->default('1D');
            $table->integer('period_days')->default(180);
            $table->double('win_rate_percent');
            $table->integer('total_trades');
            $table->integer('winning_trades');
            $table->integer('losing_trades');
            $table->double('profit_factor');
            $table->double('max_drawdown_percent');
            $table->double('net_profit_percent');
            $table->json('trade_logs')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('backtest_results');
    }
};
