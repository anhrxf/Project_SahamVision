<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoricalPrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_id',
        'timeframe',
        'date',
        'open',
        'high',
        'low',
        'close',
        'volume',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'open' => 'double',
        'high' => 'double',
        'low' => 'double',
        'close' => 'double',
        'volume' => 'integer',
    ];

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }
}
