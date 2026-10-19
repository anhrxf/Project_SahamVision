<?php

namespace App\Http\Controllers;

use App\Models\Signal;
use App\Models\Stock;
use App\Services\MarketDataManager;
use App\Services\StockDataService;

class DashboardController extends Controller
{
    public function __construct(
        protected StockDataService $stockService,
        protected MarketDataManager $marketDataManager
    ) {}

    public function index()
    {
        // 1. Ticker kartu atas — hanya saham IDX aktif yang representatif (sinkronisasi realtime Yahoo)
        $tickerSymbols = ['BBCA.JK', 'BBRI.JK', 'BMRI.JK', 'BBNI.JK', 'ASII.JK', 'TLKM.JK'];
        $this->marketDataManager->getBatchQuotes($tickerSymbols);

        $tickers = Stock::whereIn('symbol', $tickerSymbols)
            ->where('is_active', true)
            ->get();

        // 2. Sinyal peluang beli aktif dengan skor konfluensi tinggi
        $highAccuracySignals = Signal::with('stock')
            ->where('status', 'ACTIVE')
            ->whereIn('signal_type', ['STRONG BUY', 'BUY'])
            ->where('confidence_score', '>=', 75)
            ->orderBy('confidence_score', 'desc')
            ->take(6)
            ->get();

        // 3. Watchlist semua saham aktif (hanya IDX)
        $allWatchlist = Stock::where('is_active', true)
            ->where('category', 'idx')
            ->orderBy('accuracy_rating', 'desc')
            ->get();

        // 4. Running Trades Stream
        $runningTrades = $this->stockService->getRunningTrades();

        // 5. Top Gainers & Losers dari saham IDX aktif
        $topGainers = Stock::where('is_active', true)->where('category', 'idx')
            ->orderBy('change_percent', 'desc')->take(5)->get();
        $topLosers = Stock::where('is_active', true)->where('category', 'idx')
            ->orderBy('change_percent', 'asc')->take(5)->get();
        $volumeLeaders = Stock::where('is_active', true)->where('category', 'idx')
            ->orderBy('volume', 'desc')->take(5)->get();

        // 6. Akumulasi asing (net buy) dari saham aktif
        $topAccumulation = Stock::where('is_active', true)
            ->where('category', 'idx')
            ->where('foreign_net_flow', '>', 0)
            ->orderBy('foreign_net_flow', 'desc')
            ->take(5)
            ->get();

        // 7. Statistik pasar — tidak ada klaim akurasi palsu
        $totalStocks = Stock::where('is_active', true)->where('category', 'idx')->count();
        $activeSignalsCount = Signal::where('status', 'ACTIVE')->count();

        // winRateStats — belum ada data backtest nyata yang cukup
        $winRateStats = [
            'label' => 'Belum tersedia — data historis belum cukup',
        ];

        // Market sentiment dihitung secara dinamis dari data breadth dan IHSG nyata via MarketDataManager
        $breadthResult = $this->marketDataManager->getMarketBreadth();
        $breadthData = $breadthResult['data'] ?? [];
        $ihsgData = $breadthData['ihsg'] ?? [];
        $breadthCounts = $breadthData['breadth'] ?? [];

        $ihsgPct = (float) ($ihsgData['change_percent'] ?? (config('market.ihsg.pct') ?? 0));
        $advances = (int) ($breadthCounts['advances'] ?? (config('market.ihsg.breadth_up') ?? 0));
        $declines = (int) ($breadthCounts['declines'] ?? (config('market.ihsg.breadth_down') ?? 0));
        $unchanged = (int) ($breadthCounts['unchanged'] ?? (config('market.ihsg.breadth_unchanged') ?? 0));

        $totalActive = $advances + $declines + $unchanged;
        $score = $totalActive > 0 ? (int) round(($advances / $totalActive) * 100) : 50;

        if ($score >= 70) {
            $status = 'SANGAT OPTIMIS (Greed)';
            $color = 'green';
        } elseif ($score >= 55) {
            $status = 'OPTIMIS';
            $color = 'emerald';
        } elseif ($score >= 45) {
            $status = 'NETRAL';
            $color = 'yellow';
        } elseif ($score >= 30) {
            $status = 'HATI-HATI';
            $color = 'orange';
        } else {
            $status = 'SANGAT TAKUT (Fear)';
            $color = 'red';
        }

        $direction = $ihsgPct >= 0 ? 'naik' : 'turun';
        $formattedPct = number_format(abs($ihsgPct), 2, ',', '.');
        $dateStr = now('Asia/Jakarta')->translatedFormat('d M Y');

        $marketSentiment = [
            'score' => $score,
            'status' => $status,
            'color' => $color,
            'description' => "IHSG {$direction} {$formattedPct}% per {$dateStr}. Breadth: {$advances} naik / {$declines} turun / {$unchanged} stagnan.",
        ];

        return view('dashboard', compact(
            'tickers',
            'highAccuracySignals',
            'allWatchlist',
            'runningTrades',
            'topGainers',
            'topLosers',
            'volumeLeaders',
            'topAccumulation',
            'totalStocks',
            'activeSignalsCount',
            'winRateStats',
            'marketSentiment'
        ));
    }
}
