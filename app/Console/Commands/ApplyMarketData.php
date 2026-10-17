<?php

namespace App\Console\Commands;

use App\Models\Stock;
use Illuminate\Console\Command;

class ApplyMarketData extends Command
{
    protected $signature   = 'market:apply';
    protected $description = 'Terapkan data penutupan pasar dari config/market.php ke tabel stocks';

    public function handle(): int
    {
        // 1. Nonaktifkan kategori non-IDX
        $disabled = Stock::whereIn('category', ['us_stock', 'crypto', 'commodity'])
            ->update(['is_active' => false]);
        $this->line("Dinonaktifkan (us_stock/crypto/commodity): {$disabled} saham");

        // 2. Data terverifikasi
        $verified = config('market.verified_quotes', []);
        $vCount   = 0;
        foreach ($verified as $sym => $q) {
            $rows = Stock::where('symbol', $sym)->update([
                'current_price'  => $q['close'],
                'change_price'   => $q['change'],
                'change_percent' => $q['pct'],
                'previous_close' => $q['prev_close'],
                'day_high'       => $q['close'],
                'day_low'        => $q['close'],
                'data_source'    => 'verified',
            ]);
            $vCount += $rows;
        }
        $this->line("Terverifikasi diterapkan: {$vCount} baris");

        // 3. Data estimasi
        $estimated = config('market.estimated_quotes', []);
        $eCount    = 0;
        foreach ($estimated as $sym => $q) {
            $rows = Stock::where('symbol', $sym)->update([
                'current_price'  => $q['close'],
                'change_price'   => $q['change'],
                'change_percent' => $q['pct'],
                'previous_close' => $q['prev_close'],
                'day_high'       => $q['close'],
                'day_low'        => $q['close'],
                'data_source'    => 'estimate',
            ]);
            $eCount += $rows;
        }
        $this->line("Estimasi diterapkan: {$eCount} baris");

        $this->info('Selesai: data pasar diterapkan.');
        return Command::SUCCESS;
    }
}
