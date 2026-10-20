<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Clean up orphan IDX stocks not in the official BEI CSV.
     * These have board = NULL and are waran/rights/delisted symbols.
     * Also remove duplicate META record (without .JK suffix).
     */
    public function up(): void
    {
        // Orphan IDX symbols not in BEI CSV (waran, rights, delisted)
        $orphanSymbols = ['CNTB.JK', 'FINN.JK', 'GOTOM.JK', 'MAMIP.JK', 'MYRXP.JK', 'RMBA.JK', 'TURI.JK'];

        // Also the duplicate META without .JK suffix
        $allSymbols = array_merge($orphanSymbols, ['META']);

        $stockIds = DB::table('stocks')
            ->whereIn('symbol', $allSymbols)
            ->pluck('id')
            ->toArray();

        if (! empty($stockIds)) {
            DB::table('signals')->whereIn('stock_id', $stockIds)->delete();
            DB::table('historical_prices')->whereIn('stock_id', $stockIds)->delete();
            DB::table('paper_trades')->whereIn('stock_id', $stockIds)->delete();
            DB::table('stocks')->whereIn('id', $stockIds)->delete();
        }
    }

    public function down(): void
    {
        // Data cleanup is not reversible
    }
};
