<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Services\ConfluenceSignalEngine;
use App\Services\MarketDataManager;
use App\Services\MarketStatusService;
use App\Services\YahooFinanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ScreenerController extends Controller
{
    public function __construct(
        protected ConfluenceSignalEngine $confluenceEngine,
        protected MarketDataManager $marketData,
        protected YahooFinanceService $yahoo,
    ) {}

    public function index(Request $request)
    {
        $preset = $request->get('preset', 'TOP_PICKS');
        if ($preset === 'ALL') {
            $preset = 'TOP_PICKS';
        }
        $category = $request->get('category', 'idx');

        $query = Stock::with(['latestSignal'])->where('is_active', true);

        // Separate stock and forex data completely: NEVER MIX
        if ($category === 'forex' || $category === 'commodity') {
            // Forex/Commodity screener
            $query->where('category', $category);

            // Only prime liquid investable pairs
            $investableForex = [
                'EURUSD', 'GBPUSD', 'USDJPY', 'AUDUSD', 'USDCHF', 'USDCAD', 'NZDUSD',
                'EURGBP', 'EURJPY', 'GBPJPY', 'AUDJPY', 'CADJPY', 'CHFJPY', 'EURAUD',
            ];
            $query->where(function ($q) use ($investableForex) {
                $q->whereIn('symbol', $investableForex)
                    ->orWhereIn('symbol', ['XAUUSD', 'XAGUSD', 'XAU-USD', 'XAG-USD']);
            });
        } else {
            // Stock screener: IDX only, no forex/commodity
            $query->where('category', 'idx');

            // 1. Exclude distressed/bankrupt stocks (Pemantauan Khusus / FCA / Suspend)
            $query->where(function ($q) {
                $q->whereNull('board')
                    ->orWhere('board', '!=', 'Pemantauan Khusus');
            });

            // 2. Filter out penny (< Rp 50) and zero-volume dead stocks
            $query->where('current_price', '>=', 50)
                ->where('volume', '>', 0);
        }

        // Apply Presets targeted strictly for high-conviction investing (STRONG BUY & BUY only)
        match ($preset) {
            'BUY_SIGNALS' => $query->whereHas('latestSignal', function ($q) {
                $q->whereIn('signal_type', ['STRONG BUY', 'BUY'])
                    ->where('confidence_score', '>=', 70);
            })->orderBy('accuracy_rating', 'desc'),

            'BLUE_CHIPS' => $query->where('category', 'idx')
                ->where('board', 'Utama')
                ->where('volume', '>=', 50000)
                ->whereHas('latestSignal', function ($q) {
                    $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
                })
                ->orderBy('volume', 'desc'),

            'BANDAR_ACCUMULATION' => $query->where('foreign_net_flow', '>', 0)
                ->whereHas('latestSignal', function ($q) {
                    $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
                })
                ->orderBy('foreign_net_flow', 'desc'),

            'GOLDEN_CROSS' => $query->whereHas('latestSignal', function ($q) {
                $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
            })->orderBy('change_percent', 'desc'),

            'RSI_OVERSOLD' => $query->whereHas('latestSignal', function ($q) {
                $q->whereIn('signal_type', ['STRONG BUY', 'BUY'])
                    ->where('confidence_score', '>=', 65);
            })->orderBy('accuracy_rating', 'desc'),

            'DIVIDEND_VALUE' => $query->where('category', 'idx')
                ->whereNotNull('pe_ratio')
                ->where('pe_ratio', '>', 0)
                ->where('pe_ratio', '<=', 20)
                ->where('pbv_ratio', '>', 0)
                ->where('pbv_ratio', '<=', 4)
                ->whereHas('latestSignal', function ($q) {
                    $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
                })
                ->orderBy('pe_ratio', 'asc'),

            'HIGH_ACCURACY' => $query->where('accuracy_rating', '>=', 80)
                ->whereHas('latestSignal', function ($q) {
                    $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
                })->orderBy('accuracy_rating', 'desc'),

            // Default 'TOP_PICKS' — hanya instrumen dengan sinyal beli terkonfirmasi
            default => $query->whereHas('latestSignal', function ($sq) {
                $sq->whereIn('signal_type', ['STRONG BUY', 'BUY'])
                    ->where('confidence_score', '>=', 70);
            })->orderBy('accuracy_rating', 'desc'),
        };

        // Take top 50 high-conviction candidates
        $stocks = $query->take(50)->get();

        // Real-time synchronization: sync prices for the screened items via MarketDataManager / Yahoo Finance
        $symbolsToSync = $stocks->pluck('symbol')->toArray();
        if (! empty($symbolsToSync)) {
            $cacheKey = 'screener_sync_'.md5(implode(',', $symbolsToSync));
            $batchQuotes = Cache::remember($cacheKey, 30, function () use ($symbolsToSync) {
                return $this->marketData->getBatchQuotes($symbolsToSync);
            });

            foreach ($stocks as $stock) {
                $clean = strtoupper(trim(str_replace(['.JK', '^'], '', $stock->symbol)));
                $q = $batchQuotes[$clean]['data'] ?? $batchQuotes[$stock->symbol]['data'] ?? null;
                if ($q && ! empty($q['price']) && (float) $q['price'] > 0) {
                    $newPrice = (float) $q['price'];
                    $stock->current_price = $newPrice;
                    $stock->previous_close = (float) ($q['prev_close'] ?: $stock->current_price);
                    $stock->change_price = (float) ($q['change'] ?? 0);
                    $stock->change_percent = (float) ($q['pct'] ?? 0);
                    if (! empty($q['high'])) {
                        $stock->day_high = (float) $q['high'];
                    }
                    if (! empty($q['low'])) {
                        $stock->day_low = (float) $q['low'];
                    }
                    if (! empty($q['volume'])) {
                        $stock->volume = (int) $q['volume'];
                    }
                    $stock->data_source = 'delayed';
                    $stock->save();

                    // Sinkronisasi sinyal jika harga berubah agar tidak ada selisih dengan Grafik & Analisa
                    if ($stock->latestSignal && in_array($stock->latestSignal->signal_type, ['STRONG BUY', 'BUY'])) {
                        if (abs((float) $stock->latestSignal->entry_price - $newPrice) > 0.01) {
                            try {
                                $fresh = $this->confluenceEngine->analyze($stock);
                                $stock->latestSignal->update([
                                    'signal_type' => $fresh['signal_type'],
                                    'confidence_score' => $fresh['confidence_score'],
                                    'entry_price' => $fresh['entry_price'],
                                    'stop_loss' => $fresh['stop_loss'],
                                    'take_profit_1' => $fresh['take_profit_1'],
                                    'take_profit_2' => $fresh['take_profit_2'],
                                    'take_profit_3' => $fresh['take_profit_3'],
                                    'risk_reward_ratio' => $fresh['risk_reward_ratio'],
                                    'notes' => $fresh['notes'] ?? '',
                                    'status' => 'ACTIVE',
                                    'generated_at' => now(),
                                ]);
                            } catch (\Throwable $e) {
                                // keep existing
                            }
                        }
                    }
                }
            }

            // Filter out any stocks that flipped to AVOID/NEUTRAL after real-time synchronization
            $stocks = $stocks->filter(function ($s) {
                return $s->latestSignal && in_array($s->latestSignal->signal_type, ['STRONG BUY', 'BUY']);
            });
        }

        $marketStatus = MarketStatusService::getStatus();

        return view('screener.index', compact('stocks', 'preset', 'category', 'marketStatus'));
    }
}
