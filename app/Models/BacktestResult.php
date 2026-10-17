<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BacktestResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_id',
        'strategy_name',
        'timeframe',
        'period_days',
        'win_rate_percent',
        'total_trades',
        'winning_trades',
        'losing_trades',
        'profit_factor',
        'max_drawdown_percent',
        'net_profit_percent',
        'trade_logs',
    ];

    protected $casts = [
        'win_rate_percent' => 'double',
        'total_trades' => 'integer',
        'winning_trades' => 'integer',
        'losing_trades' => 'integer',
        'profit_factor' => 'double',
        'max_drawdown_percent' => 'double',
        'net_profit_percent' => 'double',
        'trade_logs' => 'array',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }
}
