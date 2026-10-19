<?php

namespace App\Http\Controllers;

use App\Models\Signal;
use App\Models\Stock;
use App\Services\BandarmologiService;
use App\Services\ConfluenceSignalEngine;
use App\Services\MarketDataManager;
use App\Services\OrderBookProvider;
use App\Services\StockDataService;
use App\Services\TechnicalAnalysisService;
use App\Services\YahooFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockAnalysisController extends Controller
{
    public function __construct(
        protected ConfluenceSignalEngine $confluenceEngine,
        protected BandarmologiService $bandarmologiService,
        protected TechnicalAnalysisService $ta,
        protected StockDataService $stockService,
        protected YahooFinanceService $yahooService,
        protected MarketDataManager $marketManager,
        protected OrderBookProvider $orderBookProvider,
    ) {}

    public function show(Request $request, string $symbol): View|JsonResponse
    {
        $clean = $this->marketManager->cleanSymbol($symbol);
        $stock = Stock::where('symbol', $clean)
            ->orWhere('symbol', $clean.'.JK')
            ->orWhere('symbol', $clean.'-USD')
            ->firstOrFail();

        // Ambil live quote dari gateway terpadu MarketDataManager
        $quoteEnvelope = $this->marketManager->getQuote($stock->symbol);
        $liveQuote = $quoteEnvelope['data'] ?? null;
        if ($liveQuote && ! empty($liveQuote['price']) && (float) $liveQuote['price'] > 0) {
            $close = (float) $liveQuote['price'];
            $prev = (float) ($liveQuote['prev_close'] ?: $close);
            $change = (float) ($liveQuote['change'] ?? round($close - $prev, 2));
            $pct = (float) ($liveQuote['pct'] ?? ($prev > 0 ? round(($change / $prev) * 100, 2) : 0));

            $stock->update([
                'current_price' => $close,
                'previous_close' => $prev,
                'change_price' => $change,
                'change_percent' => $pct,
                'day_high' => (float) ($liveQuote['high'] ?? $stock->day_high ?: $close),
                'day_low' => (float) ($liveQuote['low'] ?? $stock->day_low ?: $close),
                'volume' => (int) ($liveQuote['volume'] ?? $stock->volume ?: 0),
                'data_source' => $quoteEnvelope['source'] === 'goapi' ? 'verified' : ($quoteEnvelope['source'] === 'yahoo' ? 'delayed' : ($stock->data_source ?? 'delayed')),
            ]);
            $stock->refresh();
        }

        // Ambil candle data dari MarketDataManager (didukung fallback DB historical)
        $candlesEnvelope = $this->marketManager->getCandles($stock->symbol, '1D');
        $candleData = $candlesEnvelope['data'] ?? [];
        if (empty($candleData)) {
            $historical = $stock->historicalPrices()->orderBy('date', 'asc')->take(120)->get();
            if ($historical->isNotEmpty()) {
                $candleData = $historical->map(function ($p) {
                    return [
                        'time' => $p->date->format('Y-m-d'),
                        'open' => (float) $p->open,
                        'high' => (float) $p->high,
                        'low' => (float) $p->low,
                        'close' => (float) $p->close,
                        'volume' => (int) $p->volume,
                    ];
                })->toArray();
            } else {
                $candleData = $this->stockService->getCandlesForApi($stock, '1D');
            }
        }

        // Run fresh confluence analysis
        $analysis = $this->confluenceEngine->analyze($stock, $candleData);

        // Update / synchronize signal in database so Sinyal Akurat and Grafik & Analisa are ALWAYS 100% in sync
        $signal = Signal::updateOrCreate(
            ['stock_id' => $stock->id],
            [
                'signal_type' => $analysis['signal_type'],
                'timeframe' => '1D',
                'entry_price' => $analysis['entry_price'],
                'stop_loss' => $analysis['stop_loss'],
                'take_profit_1' => $analysis['take_profit_1'],
                'take_profit_2' => $analysis['take_profit_2'],
                'take_profit_3' => $analysis['take_profit_3'],
                'risk_reward_ratio' => $analysis['risk_reward_ratio'],
                'confidence_score' => $analysis['confidence_score'],
                'confluence_factors' => $analysis['confluence_factors'],
                'status' => 'ACTIVE',
                'current_pnl_percent' => 0.0,
                'notes' => $analysis['notes'],
                'generated_at' => now(),
            ]
        );

        // Run bandarmologi analysis
        $bandarmologi = $this->bandarmologiService->analyzeFlow($stock, $candleData);

        // Generate authentic Stockbit Orderbook
        $orderbook = $this->orderBookProvider->getOrderBook($stock);

        // Peer stocks in the same category
        $peers = Stock::where('category', $stock->category)
            ->where('id', '!=', $stock->id)
            ->take(5)
            ->get();

        // TradingView Widget Symbol Mapping
        $tvSymbol = match ($stock->category) {
            'idx' => 'IDX:'.$stock->clean_symbol,
            'us_stock' => 'NASDAQ:'.$stock->clean_symbol,
            'crypto' => 'BINANCE:'.str_replace('-', '', $stock->symbol).'T',
            'commodity' => 'OANDA:XAUUSD',
            default => 'IDX:'.$stock->clean_symbol,
        };

        if ($request->wantsJson() || $request->ajax() || $request->boolean('json')) {
            return response()->json([
                'status' => 'success',
                'symbol' => $stock->clean_symbol,
                'full_symbol' => $stock->symbol,
                'stock' => [
                    'id' => $stock->id,
                    'symbol' => $stock->clean_symbol,
                    'full_symbol' => $stock->symbol,
                    'name' => $stock->name,
                    'category' => $stock->category,
                    'sector' => $stock->sector,
                    'board' => $stock->board,
                    'current_price' => (float) $stock->current_price,
                    'formatted_price' => $stock->formatted_price,
                    'change_price' => (float) $stock->change_price,
                    'change_percent' => (float) $stock->change_percent,
                    'day_high' => (float) $stock->day_high,
                    'day_low' => (float) $stock->day_low,
                    'volume' => (int) $stock->volume,
                    'pe_ratio' => $stock->pe_ratio,
                    'pbv_ratio' => $stock->pbv_ratio,
                    'market_cap' => $stock->market_cap,
                    'accuracy_rating' => $stock->accuracy_rating,
                    'data_source' => $stock->data_source,
                ],
                'analysis' => $analysis,
                'bandarmologi' => $bandarmologi,
                'orderbook' => $orderbook,
                'candle_data' => $candleData,
                'tv_symbol' => $tvSymbol,
            ]);
        }

        return view('stocks.show', compact(
            'stock',
            'analysis',
            'bandarmologi',
            'orderbook',
            'signal',
            'peers',
            'candleData',
            'tvSymbol'
        ));
    }
}
