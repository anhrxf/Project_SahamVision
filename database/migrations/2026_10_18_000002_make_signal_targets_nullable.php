<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signals', function (Blueprint $table) {
            $table->double('entry_price')->nullable()->change();
            $table->double('stop_loss')->nullable()->change();
            $table->double('take_profit_1')->nullable()->change();
            $table->double('take_profit_2')->nullable()->change();
            $table->double('take_profit_3')->nullable()->change();
            $table->double('risk_reward_ratio')->nullable()->change();
        });

        // Migrasi data: sinyal SELL dan STRONG SELL milik saham idx diubah menjadi AVOID dengan target dikosongkan
        $idxStockIds = DB::table('stocks')
            ->where('category', 'idx')
            ->pluck('id');

        DB::table('signals')
            ->whereIn('stock_id', $idxStockIds)
            ->whereIn('signal_type', ['SELL', 'STRONG SELL'])
            ->update([
                'signal_type'       => 'AVOID',
                'entry_price'       => null,
                'stop_loss'         => null,
                'take_profit_1'     => null,
                'take_profit_2'     => null,
                'take_profit_3'     => null,
                'risk_reward_ratio' => null,
            ]);
    }

    public function down(): void
    {
        Schema::table('signals', function (Blueprint $table) {
            $table->double('entry_price')->nullable(false)->change();
            $table->double('stop_loss')->nullable(false)->change();
            $table->double('take_profit_1')->nullable(false)->change();
            $table->double('take_profit_2')->nullable(false)->change();
            $table->double('take_profit_3')->nullable(false)->change();
            $table->double('risk_reward_ratio')->default(2.0)->nullable(false)->change();
        });
    }
};
