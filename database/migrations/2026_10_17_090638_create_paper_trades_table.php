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
        Schema::create('paper_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_id')->constrained('stocks')->onDelete('cascade');
            $table->foreignId('signal_id')->nullable()->constrained('signals')->onDelete('set null');
            $table->string('trade_type')->default('BUY'); // BUY, SELL
            $table->double('entry_price');
            $table->integer('shares_count'); // lot / share count
            $table->double('total_invested');
            $table->double('stop_loss')->nullable();
            $table->double('take_profit')->nullable();
            $table->double('exit_price')->nullable();
            $table->string('status')->default('OPEN')->index(); // OPEN, CLOSED
            $table->double('realized_pnl')->default(0);
            $table->double('realized_pnl_percent')->default(0);
            $table->string('close_reason')->nullable(); // TAKE_PROFIT, STOP_LOSS, MANUAL
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('paper_trades');
    }
};
