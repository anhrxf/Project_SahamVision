<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Signal extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_id',
        'signal_type',
        'timeframe',
        'entry_price',
        'stop_loss',
        'take_profit_1',
        'take_profit_2',
        'take_profit_3',
        'risk_reward_ratio',
        'confidence_score',
        'confluence_factors',
        'status',
        'current_pnl_percent',
        'notes',
        'generated_at',
    ];

    protected $casts = [
        'entry_price' => 'double',
        'stop_loss' => 'double',
        'take_profit_1' => 'double',
        'take_profit_2' => 'double',
        'take_profit_3' => 'double',
        'risk_reward_ratio' => 'double',
        'confidence_score' => 'integer',
        'confluence_factors' => 'array',
        'current_pnl_percent' => 'double',
        'generated_at' => 'datetime',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    public function getSignalBadgeClassAttribute(): string
    {
        return match ($this->signal_type) {
            'STRONG BUY' => 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30',
            'BUY' => 'bg-green-500/20 text-green-400 border border-green-500/30',
            'NEUTRAL' => 'bg-amber-500/20 text-amber-400 border border-amber-500/30',
            'AVOID' => 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
            'STRONG SELL' => 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
            'SELL' => 'bg-red-500/20 text-red-400 border border-red-500/30',
            default => 'bg-slate-500/20 text-slate-400 border border-slate-500/30',
        };
    }

    public function getSignalLabelAttribute(): string
    {
        return match ($this->signal_type) {
            'STRONG BUY' => 'BELI KUAT',
            'BUY' => 'BELI',
            'NEUTRAL' => 'PANTAU',
            'AVOID' => 'HINDARI',
            'STRONG SELL' => 'JUAL KUAT',
            'SELL' => 'JUAL',
            default => $this->signal_type,
        };
    }

    public function getTp1PctAttribute(): ?float
    {
        if (! $this->entry_price || ! $this->take_profit_1 || $this->entry_price <= 0) {
            return null;
        }

        return round((($this->take_profit_1 - $this->entry_price) / $this->entry_price) * 100, 2);
    }

    public function getTp2PctAttribute(): ?float
    {
        if (! $this->entry_price || ! $this->take_profit_2 || $this->entry_price <= 0) {
            return null;
        }

        return round((($this->take_profit_2 - $this->entry_price) / $this->entry_price) * 100, 2);
    }

    public function getTp3PctAttribute(): ?float
    {
        if (! $this->entry_price || ! $this->take_profit_3 || $this->entry_price <= 0) {
            return null;
        }

        return round((($this->take_profit_3 - $this->entry_price) / $this->entry_price) * 100, 2);
    }

    public function getSlPctAttribute(): ?float
    {
        if (! $this->entry_price || ! $this->stop_loss || $this->entry_price <= 0) {
            return null;
        }

        return round((($this->stop_loss - $this->entry_price) / $this->entry_price) * 100, 2);
    }

    public function isTp1Hit(?float $price = null, ?float $high = null): bool
    {
        if (! $this->take_profit_1 || $this->take_profit_1 <= 0) {
            return false;
        }

        $checkPrice = $price ?? $this->stock?->current_price ?? 0;
        $checkHigh = $high ?? $this->stock?->day_high ?? 0;

        return ($checkPrice > 0 && $checkPrice >= $this->take_profit_1) || ($checkHigh > 0 && $checkHigh >= $this->take_profit_1);
    }

    public function isTp2Hit(?float $price = null, ?float $high = null): bool
    {
        if (! $this->take_profit_2 || $this->take_profit_2 <= 0) {
            return false;
        }

        $checkPrice = $price ?? $this->stock?->current_price ?? 0;
        $checkHigh = $high ?? $this->stock?->day_high ?? 0;

        return ($checkPrice > 0 && $checkPrice >= $this->take_profit_2) || ($checkHigh > 0 && $checkHigh >= $this->take_profit_2);
    }

    public function isTp3Hit(?float $price = null, ?float $high = null): bool
    {
        if (! $this->take_profit_3 || $this->take_profit_3 <= 0) {
            return false;
        }

        $checkPrice = $price ?? $this->stock?->current_price ?? 0;
        $checkHigh = $high ?? $this->stock?->day_high ?? 0;

        return ($checkPrice > 0 && $checkPrice >= $this->take_profit_3) || ($checkHigh > 0 && $checkHigh >= $this->take_profit_3);
    }

    public function isSlHit(?float $price = null, ?float $low = null): bool
    {
        if (! $this->stop_loss || $this->stop_loss <= 0) {
            return false;
        }

        $checkPrice = $price ?? $this->stock?->current_price ?? 0;
        $checkLow = $low ?? $this->stock?->day_low ?? 0;

        return ($checkPrice > 0 && $checkPrice <= $this->stop_loss) || ($checkLow > 0 && $checkLow <= $this->stop_loss);
    }
}
