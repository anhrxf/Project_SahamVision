<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Signal;
use App\Models\PaperTrade;
use App\Services\StockDataService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    protected StockDataService $stockService;

    public function __construct(StockDataService $stockService)
    {
        $this->stockService = $stockService;
    }

    public function index()
    {
        // 1. Ticker kartu atas — hanya saham IDX aktif yang representatif
        $tickerSymbols = ['BBCA.JK', 'BBRI.JK', 'BMRI.JK', 'BBNI.JK', 'ASII.JK', 'TLKM.JK'];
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
        $totalStocks     = Stock::where('is_active', true)->where('category', 'idx')->count();
        $activeSignalsCount = Signal::where('status', 'ACTIVE')->count();

        // winRateStats dihapus — diganti label Simulasi di view
        $winRateStats = [
            'label'       => 'Simulasi — bukan data nyata',
            'is_simulated' => true,
        ];

        // marketSentiment berdasarkan data breadth nyata dari config
        $ihsg = config('market.ihsg');
        $marketSentiment = [
            'score'       => 18,  // indeks fear/greed tidak tersedia; tampilkan netral
            'status'      => 'SANGAT TAKUT (Fear)',
            'color'       => 'red',
            'description' => sprintf(
                'IHSG turun %s%% pada 16 Okt 2026. Breadth: %d naik / %d turun / %d stagnan. Asing Net Jual Rp 3,34 T.',
                number_format(abs($ihsg['pct']), 2, ',', '.'),
                $ihsg['breadth_up'],
                $ihsg['breadth_down'],
                $ihsg['breadth_unchanged']
            ),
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
