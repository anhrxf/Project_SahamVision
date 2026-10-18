<?php

namespace App\Http\Controllers;

use App\Models\PaperTrade;
use App\Models\Stock;
use App\Services\MarketDataManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PortfolioController extends Controller
{
    /**
     * Tampilkan halaman Portofolio & Jurnal Investasi.
     */
    public function index(Request $request, MarketDataManager $mdm): View
    {
        $openTrades = PaperTrade::with('stock', 'signal')
            ->where('status', 'OPEN')
            ->orderBy('opened_at', 'desc')
            ->get();

        $closedTrades = PaperTrade::with('stock')
            ->where('status', 'CLOSED')
            ->orderBy('closed_at', 'desc')
            ->get();

        // Ambil realtime quote untuk seluruh posisi terbuka melalui MarketDataManager
        $openSymbols = $openTrades->map(fn ($t) => $t->stock?->symbol)->filter()->unique()->values()->all();
        $liveQuotes = ! empty($openSymbols) ? $mdm->getBatchQuotes($openSymbols) : [];

        // Hitung mark-to-market untuk setiap posisi terbuka
        $enrichedPositions = $openTrades->map(function ($trade) use ($liveQuotes) {
            $sym = $trade->stock?->symbol;
            $livePrice = null;
            $source = 'db';

            if ($sym && isset($liveQuotes[$sym]['data']['price']) && $liveQuotes[$sym]['data']['price'] > 0) {
                $livePrice = (float) $liveQuotes[$sym]['data']['price'];
                $source = $liveQuotes[$sym]['source'] ?? 'live';
            } elseif ($trade->stock?->last_price && $trade->stock->last_price > 0) {
                $livePrice = (float) $trade->stock->last_price;
            } else {
                $livePrice = (float) $trade->entry_price;
            }

            $shares = (int) $trade->shares_count;
            $lots = (int) round($shares / 100);
            $entryPrice = (float) $trade->entry_price;
            $costBasis = (float) ($trade->total_invested > 0 ? $trade->total_invested : $entryPrice * $shares);
            $marketValue = $livePrice * $shares;

            if ($trade->trade_type === 'BUY') {
                $unrealizedPnl = ($livePrice - $entryPrice) * $shares;
            } else {
                $unrealizedPnl = ($entryPrice - $livePrice) * $shares;
            }

            $unrealizedPnlPct = $costBasis > 0 ? round(($unrealizedPnl / $costBasis) * 100, 2) : 0.0;

            return [
                'trade' => $trade,
                'symbol' => $trade->stock?->symbol ?? 'UNKNOWN',
                'clean_symbol' => preg_replace('/\.JK$/i', '', $trade->stock?->symbol ?? ''),
                'name' => $trade->stock?->name ?? 'Saham IDX',
                'sector' => $trade->stock?->sector ?? 'Umum',
                'trade_type' => $trade->trade_type,
                'shares' => $shares,
                'lots' => $lots,
                'entry_price' => $entryPrice,
                'current_price' => $livePrice,
                'cost_basis' => $costBasis,
                'market_value' => $marketValue,
                'unrealized_pnl' => $unrealizedPnl,
                'unrealized_pnl_pct' => $unrealizedPnlPct,
                'stop_loss' => $trade->stop_loss,
                'take_profit' => $trade->take_profit,
                'opened_at' => $trade->opened_at,
                'data_source' => $source,
            ];
        });

        // Ringkasan Keuangan Portofolio
        $initialCapital = 100000000; // Modal awal: Rp 100.000.000
        $realizedPnlTotal = (float) $closedTrades->sum('realized_pnl');
        $investedCapital = (float) $enrichedPositions->sum('cost_basis');
        $currentMarketValue = (float) $enrichedPositions->sum('market_value');
        $unrealizedPnlTotal = (float) $enrichedPositions->sum('unrealized_pnl');

        $cashBalance = $initialCapital + $realizedPnlTotal - $investedCapital;
        $totalEquity = $cashBalance + $currentMarketValue;
        $totalReturnPct = $initialCapital > 0 ? round((($totalEquity - $initialCapital) / $initialCapital) * 100, 2) : 0.0;

        // Hitung bobot alokasi portofolio per posisi
        $enrichedPositions = $enrichedPositions->map(function ($pos) use ($totalEquity) {
            $pos['weight_pct'] = $totalEquity > 0 ? round(($pos['market_value'] / $totalEquity) * 100, 1) : 0.0;

            return $pos;
        });

        // Alokasi Sektoral
        $sectorBreakdown = [];
        foreach ($enrichedPositions as $pos) {
            $sec = $pos['sector'] ?: 'Lainnya';
            if (! isset($sectorBreakdown[$sec])) {
                $sectorBreakdown[$sec] = [
                    'name' => $sec,
                    'value' => 0,
                    'count' => 0,
                ];
            }
            $sectorBreakdown[$sec]['value'] += $pos['market_value'];
            $sectorBreakdown[$sec]['count']++;
        }
        $cashSectorValue = max(0, $cashBalance);
        if ($cashSectorValue > 0) {
            $sectorBreakdown['Kas Tunai'] = [
                'name' => 'Kas Tunai',
                'value' => $cashSectorValue,
                'count' => 1,
            ];
        }
        uasort($sectorBreakdown, fn ($a, $b) => $b['value'] <=> $a['value']);

        // Statistik Trading & Kinerja
        $winTrades = $closedTrades->filter(fn ($t) => $t->realized_pnl > 0);
        $lossTrades = $closedTrades->filter(fn ($t) => $t->realized_pnl < 0);
        $totalClosed = $closedTrades->count();
        $winCount = $winTrades->count();
        $lossCount = $lossTrades->count();
        $winRate = $totalClosed > 0 ? round(($winCount / $totalClosed) * 100, 1) : 0.0;

        $grossProfit = (float) $winTrades->sum('realized_pnl');
        $grossLoss = abs((float) $lossTrades->sum('realized_pnl'));
        $profitFactor = $grossLoss > 0 ? round($grossProfit / $grossLoss, 2) : ($grossProfit > 0 ? 99.9 : 0.0);

        $avgWin = $winCount > 0 ? round($grossProfit / $winCount) : 0;
        $avgLoss = $lossCount > 0 ? round($grossLoss / $lossCount) : 0;

        $portfolioSummary = [
            'initial_capital' => $initialCapital,
            'cash_balance' => $cashBalance,
            'invested_capital' => $investedCapital,
            'market_value' => $currentMarketValue,
            'total_equity' => $totalEquity,
            'unrealized_pnl' => $unrealizedPnlTotal,
            'unrealized_pnl_pct' => $investedCapital > 0 ? round(($unrealizedPnlTotal / $investedCapital) * 100, 2) : 0.0,
            'realized_pnl' => $realizedPnlTotal,
            'total_return_pct' => $totalReturnPct,
            'open_positions_count' => $enrichedPositions->count(),
            'closed_trades_count' => $totalClosed,
            'win_count' => $winCount,
            'loss_count' => $lossCount,
            'win_rate' => $winRate,
            'profit_factor' => $profitFactor,
            'avg_win' => $avgWin,
            'avg_loss' => $avgLoss,
            'cash_weight_pct' => $totalEquity > 0 ? round(($cashBalance / $totalEquity) * 100, 1) : 100.0,
            'equity_weight_pct' => $totalEquity > 0 ? round(($currentMarketValue / $totalEquity) * 100, 1) : 0.0,
        ];

        $allStocks = Stock::where('is_active', true)->orderBy('symbol')->get();

        return view('portfolio.index', [
            'portfolio' => $portfolioSummary,
            'positions' => $enrichedPositions,
            'closedTrades' => $closedTrades->take(20),
            'sectorBreakdown' => $sectorBreakdown,
            'allStocks' => $allStocks,
        ]);
    }
}
