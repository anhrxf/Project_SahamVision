<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Signal;
use App\Services\ConfluenceSignalEngine;
use App\Services\BandarmologiService;
use App\Services\TechnicalAnalysisService;
use App\Services\StockDataService;
use App\Services\YahooFinanceService;
use Illuminate\Http\Request;

class StockAnalysisController extends Controller
{
    protected ConfluenceSignalEngine $confluenceEngine;
    protected BandarmologiService $bandarmologiService;
    protected TechnicalAnalysisService $ta;
    protected StockDataService $stockService;
    protected YahooFinanceService $yahooService;

    public function __construct(
        ConfluenceSignalEngine $confluenceEngine,
        BandarmologiService $bandarmologiService,
        TechnicalAnalysisService $ta,
        StockDataService $stockService,
        YahooFinanceService $yahooService
    ) {
        $this->confluenceEngine = $confluenceEngine;
        $this->bandarmologiService = $bandarmologiService;
        $this->ta = $ta;
        $this->stockService = $stockService;
        $this->yahooService = $yahooService;
    }

    public function show($symbol)
    {
        $stock = Stock::where('symbol', $symbol)
            ->orWhere('symbol', $symbol . '.JK')
            ->orWhere('symbol', $symbol . '-USD')
            ->firstOrFail();

        // Ambil quote live dari Yahoo Finance & update DB jika bukan data verified
        $liveQuote = $this->yahooService->getQuote($stock->symbol);
        if ($liveQuote && $liveQuote['price'] > 0 && $stock->data_source !== 'verified') {
            $close = (float) $liveQuote['price'];
            $prev  = (float) ($liveQuote['prev_close'] ?: $close);
            $stock->update([
                'current_price'   => $close,
                'previous_close'  => $prev,
                'change_price'    => round($close - $prev, 2),
                'change_percent'  => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                'day_high'        => (float) $liveQuote['high'],
                'day_low'         => (float) $liveQuote['low'],
                'volume'          => (int) $liveQuote['volume'],
                'data_source'     => 'delayed',
            ]);
            $stock->refresh();
        }

        // Ambil data candle: prioritas Yahoo Finance live
        $candleData = [];
        $yfCandles = $this->yahooService->getCandles($stock->symbol, '1D');
        if (count($yfCandles) >= 30) {
            $candleData = $yfCandles;
        } else {
            $historical = $stock->historicalPrices()->orderBy('date', 'asc')->take(120)->get();
            if ($historical->isNotEmpty()) {
                $candleData = $historical->map(function ($p) {
                    return [
                        'time'   => $p->date->format('Y-m-d'),
                        'open'   => (float) $p->open,
                        'high'   => (float) $p->high,
                        'low'    => (float) $p->low,
                        'close'  => (float) $p->close,
                        'volume' => (int) $p->volume,
                    ];
                })->toArray();
            } else {
                $candleData = $this->stockService->getCandlesForApi($stock, '1D');
            }
        }

        // Run fresh confluence analysis
        $analysis = $this->confluenceEngine->analyze($stock, $candleData);

        // Run bandarmologi analysis
        $bandarmologi = $this->bandarmologiService->analyzeFlow($stock, $candleData);

        // Generate authentic Stockbit Orderbook
        $orderbook = $this->stockService->generateOrderbook($stock);

        // Latest signal recorded
        $signal = $stock->latestSignal;

        // Peer stocks in the same category
        $peers = Stock::where('category', $stock->category)
            ->where('id', '!=', $stock->id)
            ->take(5)
            ->get();

        // TradingView Widget Symbol Mapping
        $tvSymbol = match($stock->category) {
            'idx' => 'IDX:' . $stock->clean_symbol,
            'us_stock' => 'NASDAQ:' . $stock->clean_symbol,
            'crypto' => 'BINANCE:' . str_replace('-', '', $stock->symbol) . 'T',
            'commodity' => 'OANDA:XAUUSD',
            default => 'IDX:' . $stock->clean_symbol
        };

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
