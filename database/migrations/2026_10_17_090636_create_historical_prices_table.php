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
        Schema::create('historical_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_id')->constrained('stocks')->onDelete('cascade');
            $table->string('timeframe')->default('1d')->index(); // 1d, 4h, 1h
            $table->date('date')->index();
            $table->double('open');
            $table->double('high');
            $table->double('low');
            $table->double('close');
            $table->bigInteger('volume')->default(0);
            $table->timestamps();

            $table->unique(['stock_id', 'timeframe', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('historical_prices');
    }
};
