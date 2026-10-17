<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Signal;
use App\Models\PaperTrade;
use Illuminate\Http\Request;

class PaperTradingController extends Controller
{
    public function index()
    {
        $openTrades = PaperTrade::with('stock', 'signal')
            ->where('status', 'OPEN')
            ->orderBy('opened_at', 'desc')
            ->get();

        $closedTrades = PaperTrade::with('stock')
            ->where('status', 'CLOSED')
            ->orderBy('closed_at', 'desc')
            ->take(15)
            ->get();

        $allStocks = Stock::where('is_active', true)->orderBy('symbol')->get();

        // Calculate Portfolio Balance
        $initialCapital = 100000000; // Rp 100.000.000
        $realizedPnlTotal = PaperTrade::where('status', 'CLOSED')->sum('realized_pnl');
        $investedOpen = $openTrades->sum('total_invested');
        $unrealizedPnlTotal = $openTrades->sum(fn($t) => $t->unrealized_pnl);

        $cashBalance = $initialCapital + $realizedPnlTotal - $investedOpen;
        $totalEquity = $cashBalance + $investedOpen + $unrealizedPnlTotal;
        $totalReturnPercent = round((($totalEquity - $initialCapital) / $initialCapital) * 100, 2);

        $portfolio = [
            'initial_capital' => $initialCapital,
            'cash_balance' => $cashBalance,
            'invested_capital' => $investedOpen,
            'total_equity' => $totalEquity,
            'unrealized_pnl' => $unrealizedPnlTotal,
            'realized_pnl' => $realizedPnlTotal,
            'total_return_percent' => $totalReturnPercent,
            'open_positions_count' => $openTrades->count(),
            'closed_trades_count' => $closedTrades->count(),
        ];

        return view('paper_trading.index', compact('openTrades', 'closedTrades', 'allStocks', 'portfolio'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'stock_id' => 'required|exists:stocks,id',
            'trade_type' => 'required|in:BUY,SELL',
            'shares_count' => 'required|integer|min:1',
            'entry_price' => 'nullable|numeric|min:0.01',
            'stop_loss' => 'nullable|numeric',
            'take_profit' => 'nullable|numeric',
            'signal_id' => 'nullable|exists:signals,id',
        ]);

        $stock = Stock::findOrFail($request->stock_id);
        $category = $stock->category ?? 'idx';
        $isLongOnly = config("trading.categories.{$category}", 'long_only') === 'long_only';

        if ($isLongOnly && strtoupper($request->trade_type) === 'SELL') {
            return back()->with('error', 'Instrumen saham IDX hanya mendukung posisi BUY.')->withErrors(['trade_type' => 'Instrumen saham IDX hanya mendukung posisi BUY.']);
        }

        $entryPrice = $request->filled('entry_price') ? (float)$request->entry_price : (float)$stock->current_price;
        $totalInvested = $entryPrice * (int)$request->shares_count;

        PaperTrade::create([
            'stock_id' => $stock->id,
            'signal_id' => $request->signal_id,
            'trade_type' => $request->trade_type,
            'entry_price' => $entryPrice,
            'shares_count' => (int)$request->shares_count,
            'total_invested' => $totalInvested,
            'stop_loss' => $request->stop_loss,
            'take_profit' => $request->take_profit,
            'status' => 'OPEN',
            'opened_at' => now(),
        ]);

        return redirect()->route('paper-trading.index')
            ->with('success', "Order Paper Trade untuk {$stock->symbol} berhasil dieksekusi!");
    }

    public function closeTrade(Request $request, $id)
    {
        $trade = PaperTrade::with('stock')->findOrFail($id);
        if ($trade->status === 'CLOSED') {
            return back()->with('error', 'Posisi sudah ditutup sebelumnya.');
        }

        $exitPrice = $trade->stock->current_price;
        $pnl = ($trade->trade_type === 'BUY')
            ? ($exitPrice - $trade->entry_price) * $trade->shares_count
            : ($trade->entry_price - $exitPrice) * $trade->shares_count;

        $pnlPercent = ($trade->total_invested > 0)
            ? round(($pnl / $trade->total_invested) * 100, 2)
            : 0;

        $reason = $request->input('close_reason');
        if (!in_array($reason, ['TAKE_PROFIT', 'CUT_LOSS', 'MANUAL'])) {
            if ($trade->take_profit && (($trade->trade_type === 'BUY' && $exitPrice >= $trade->take_profit) || ($trade->trade_type === 'SELL' && $exitPrice <= $trade->take_profit))) {
                $reason = 'TAKE_PROFIT';
            } elseif ($trade->stop_loss && (($trade->trade_type === 'BUY' && $exitPrice <= $trade->stop_loss) || ($trade->trade_type === 'SELL' && $exitPrice >= $trade->stop_loss))) {
                $reason = 'CUT_LOSS';
            } else {
                $reason = 'MANUAL';
            }
        }

        $trade->update([
            'exit_price' => $exitPrice,
            'status' => 'CLOSED',
            'realized_pnl' => $pnl,
            'realized_pnl_percent' => $pnlPercent,
            'close_reason' => $reason,
            'closed_at' => now(),
        ]);

        return redirect()->route('paper-trading.index')
            ->with('success', "Posisi {$trade->stock->symbol} berhasil ditutup ({$reason}) dengan PnL: " . ($pnl >= 0 ? '+' : '') . number_format($pnl, 0, ',', '.') . " ({$pnlPercent}%)");
    }

    public function reset()
    {
        PaperTrade::truncate();
        return redirect()->route('paper-trading.index')
            ->with('success', 'Portofolio Paper Trading berhasil direset ke saldo awal Rp 100.000.000.');
    }
}
