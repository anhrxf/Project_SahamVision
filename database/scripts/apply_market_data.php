<?php
// Script: apply market data to database
// Run: php artisan tinker < database/scripts/apply_market_data.php

use App\Models\Stock;

// Nonaktifkan kategori non-IDX
Stock::whereIn('category', ['us_stock', 'crypto', 'commodity'])->update(['is_active' => false]);

// Terapkan data terverifikasi
$verified = config('market.verified_quotes');
foreach ($verified as $sym => $q) {
    Stock::where('symbol', $sym)->update([
        'current_price'  => $q['close'],
        'change_price'   => $q['change'],
        'change_percent' => $q['pct'],
        'previous_close' => $q['prev_close'],
        'data_source'    => 'verified',
    ]);
}

// Terapkan data estimasi
$estimated = config('market.estimated_quotes');
foreach ($estimated as $sym => $q) {
    Stock::where('symbol', $sym)->update([
        'current_price'  => $q['close'],
        'change_price'   => $q['change'],
        'change_percent' => $q['pct'],
        'previous_close' => $q['prev_close'],
        'data_source'    => 'estimate',
    ]);
}

$inactive = Stock::where('is_active', false)->count();
$verCount = Stock::where('data_source', 'verified')->count();
$estCount = Stock::where('data_source', 'estimate')->count();

echo "Nonaktif: $inactive | Terverifikasi: $verCount | Estimasi: $estCount\n";
