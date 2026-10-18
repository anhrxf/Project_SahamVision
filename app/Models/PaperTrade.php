<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaperTrade extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_id',
        'signal_id',
        'trade_type',
        'entry_price',
        'shares_count',
        'total_invested',
        'stop_loss',
        'take_profit',
        'exit_price',
        'status',
        'realized_pnl',
        'realized_pnl_percent',
        'close_reason',
        'opened_at',
        'closed_at',
    ];

    protected $casts = [
        'entry_price' => 'double',
        'shares_count' => 'integer',
        'total_invested' => 'double',
        'stop_loss' => 'double',
        'take_profit' => 'double',
        'exit_price' => 'double',
        'realized_pnl' => 'double',
        'realized_pnl_percent' => 'double',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    public function signal(): BelongsTo
    {
        return $this->belongsTo(Signal::class);
    }

    public function getUnrealizedPnlAttribute(): float
    {
        if ($this->status === 'CLOSED') {
            return $this->realized_pnl;
        }

        $currentPrice = $this->stock->current_price ?? $this->entry_price;
        if ($this->trade_type === 'BUY') {
            return ($currentPrice - $this->entry_price) * $this->shares_count;
        } else {
            return ($this->entry_price - $currentPrice) * $this->shares_count;
        }
    }

    public function getUnrealizedPnlPercentAttribute(): float
    {
        if ($this->total_invested <= 0) {
            return 0;
        }

        return round(($this->unrealized_pnl / $this->total_invested) * 100, 2);
    }
}
