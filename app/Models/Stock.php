<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Stock extends Model
{
    use HasFactory;

    protected $fillable = [
        'symbol',
        'name',
        'category',
        'sector',
        'currency',
        'current_price',
        'previous_close',
        'change_price',
        'change_percent',
        'day_high',
        'day_low',
        'volume',
        'foreign_net_flow',
        'pe_ratio',
        'pbv_ratio',
        'market_cap',
        'accuracy_rating',
        'is_active',
        'data_source',
        'board',
        'listing_date',
        'provider_symbol',
        'currency_group',
        'pip_size',
    ];

    /**
     * Definisi Konvensi Pip Emas (XAUUSD / Gold Futures):
     * - Pip emas didefinisikan sebagai pergerakan harga $0.10 (sepuluh sen) per troy ounce (pip_size = 0.1).
     * - 1 standard lot emas = 100 troy ounce.
     * - Pergerakan 1 pip ($0.10) pada 1 standard lot bernilai 100 oz * $0.10 = $10.00 USD.
     * - Satuan cent ($0.01) disebut point (1 pip = 10 points).
     * Untuk Forex mayor standar: pip_size = 0.0001 (atau 0.01 untuk pasangan JPY).
     */
    protected $casts = [
        'current_price' => 'double',
        'previous_close' => 'double',
        'change_price' => 'double',
        'change_percent' => 'double',
        'day_high' => 'double',
        'day_low' => 'double',
        'volume' => 'integer',
        'foreign_net_flow' => 'double',
        'pe_ratio' => 'double',
        'pbv_ratio' => 'double',
        'accuracy_rating' => 'integer',
        'is_active' => 'boolean',
        'listing_date' => 'date',
        'pip_size' => 'double',
    ];

    public function historicalPrices(): HasMany
    {
        return $this->hasMany(HistoricalPrice::class)->orderBy('date', 'asc');
    }

    public function signals(): HasMany
    {
        return $this->hasMany(Signal::class)->orderBy('generated_at', 'desc');
    }

    public function latestSignal(): HasOne
    {
        return $this->hasOne(Signal::class)->latestOfMany('generated_at');
    }

    public function paperTrades(): HasMany
    {
        return $this->hasMany(PaperTrade::class)->orderBy('opened_at', 'desc');
    }

    public function backtestResults(): HasMany
    {
        return $this->hasMany(BacktestResult::class)->orderBy('created_at', 'desc');
    }

    public function getFormattedPriceAttribute(): string
    {
        if ($this->currency === 'IDR') {
            return 'Rp '.number_format($this->current_price, 0, ',', '.');
        }

        if ($this->current_price <= 0) {
            return '-';
        }

        if ($this->category === 'us_stock' || $this->category === 'crypto') {
            return '$'.number_format($this->current_price, 2, '.', ',');
        }

        $isJpy = str_contains($this->provider_symbol ?? $this->symbol, 'JPY');
        $isMetal = str_starts_with($this->symbol, 'XAU') || str_starts_with($this->symbol, 'XAG') || $this->category === 'commodity';
        $decimals = $isMetal ? 2 : ($isJpy ? 3 : 5);

        return ($isMetal ? '$' : '').number_format($this->current_price, $decimals, '.', ',');
    }

    public function getCleanSymbolAttribute(): string
    {
        return str_replace(['.JK', '-USD'], '', $this->symbol);
    }
}
