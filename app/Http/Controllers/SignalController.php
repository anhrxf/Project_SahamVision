<?php

namespace App\Http\Controllers;

use App\Models\Signal;
use App\Services\MarketDataManager;
use Illuminate\Http\Request;

class SignalController extends Controller
{
    public function __construct(
        protected MarketDataManager $marketManager,
    ) {}

    public function index(Request $request)
    {
        // Halaman sinyal saham: HANYA saham IDX, tidak ada forex/commodity
        $query = Signal::with('stock')
            ->where('status', 'ACTIVE')
            ->whereHas('stock', function ($q) {
                $q->where('category', 'idx')
                    ->where('is_active', true);
            });

        // Exclude suspended stocks (Pemantauan Khusus) from BUY recommendations
        if (! $request->filled('type') || in_array($request->type, ['all', 'STRONG BUY', 'BUY'])) {
            $query->where(function ($q) use ($request) {
                if ($request->filled('type') && in_array($request->type, ['STRONG BUY', 'BUY'])) {
                    // When filtering for BUY signals, exclude suspended stocks entirely
                    $q->whereHas('stock', function ($sq) {
                        $sq->where(function ($w) {
                            $w->whereNull('board')
                                ->orWhere('board', '!=', 'Pemantauan Khusus');
                        });
                    });
                } else {
                    // For "all" view, show suspended stocks but they'll display as AVOID
                    // No additional filter needed
                }
            });
        }

        // Signal Type Filter (only stock-relevant types: STRONG BUY, BUY, NEUTRAL, AVOID)
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('signal_type', $request->type);
        }

        // Min Confidence Filter
        if ($request->filled('min_accuracy')) {
            $query->where('confidence_score', '>=', (int) $request->min_accuracy);
        }

        $signals = $query->orderBy('confidence_score', 'desc')->paginate(12);

        // Batch-sync live quotes for paginated stocks
        $symbols = $signals->getCollection()
            ->pluck('stock.symbol')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        if (! empty($symbols)) {
            $quotes = $this->marketManager->getBatchQuotes($symbols);
            foreach ($signals as $signal) {
                $sym = $signal->stock->symbol ?? null;
                if ($sym && isset($quotes[$sym]) && ! empty($quotes[$sym]['data'])) {
                    $q = $quotes[$sym]['data'];
                    $signal->stock->current_price = (float) ($q['price'] ?? $signal->stock->current_price);
                    $signal->stock->change_price = (float) ($q['change'] ?? $signal->stock->change_price);
                    $signal->stock->change_percent = (float) ($q['pct'] ?? $signal->stock->change_percent);
                    $signal->stock->data_source = $quotes[$sym]['source'] === 'yahoo' ? 'delayed' : ($quotes[$sym]['source'] === 'goapi' ? 'verified' : $signal->stock->data_source);
                }
            }
        }

        // Calculate Signal Metrics — IDX only
        $idxSignalBase = Signal::where('status', 'ACTIVE')
            ->whereHas('stock', fn ($q) => $q->where('category', 'idx')->where('is_active', true));

        $totalSignals = (clone $idxSignalBase)->count();
        $strongBuyCount = (clone $idxSignalBase)->where('signal_type', 'STRONG BUY')
            ->whereHas('stock', fn ($q) => $q->where(fn ($w) => $w->whereNull('board')->orWhere('board', '!=', 'Pemantauan Khusus')))
            ->count();
        $buyCount = (clone $idxSignalBase)->where('signal_type', 'BUY')
            ->whereHas('stock', fn ($q) => $q->where(fn ($w) => $w->whereNull('board')->orWhere('board', '!=', 'Pemantauan Khusus')))
            ->count();
        $neutralCount = (clone $idxSignalBase)->where('signal_type', 'NEUTRAL')->count();
        $avoidCount = (clone $idxSignalBase)->where('signal_type', 'AVOID')->count();
        $averageConfidence = round((clone $idxSignalBase)->avg('confidence_score') ?: 0, 1);

        $performance = [
            'total_signals' => $totalSignals,
            'strong_buys' => $strongBuyCount,
            'buys' => $buyCount,
            'neutrals' => $neutralCount,
            'avoids' => $avoidCount,
            'avg_confidence' => $averageConfidence,
            'avg_rrr' => '1 : 2.4',
        ];

        return view('signals.index', compact('signals', 'performance'));
    }

    public function forexSignals(Request $request)
    {
        // Halaman sinyal forex: HANYA forex/commodity, tidak ada saham IDX
        $query = Signal::with('stock')
            ->where('status', 'ACTIVE')
            ->whereHas('stock', function ($q) {
                $q->whereIn('category', ['forex', 'commodity'])
                    ->where('is_active', true);
            });

        // Signal Type Filter (forex supports BUY and SELL)
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('signal_type', $request->type);
        }

        // Category sub-filter
        if ($request->filled('category') && $request->category !== 'all') {
            $query->whereHas('stock', fn ($q) => $q->where('category', $request->category));
        }

        // Min Confidence Filter
        if ($request->filled('min_accuracy')) {
            $query->where('confidence_score', '>=', (int) $request->min_accuracy);
        }

        $signals = $query->orderBy('confidence_score', 'desc')->paginate(12);

        // Calculate Forex Signal Metrics
        $forexBase = Signal::where('status', 'ACTIVE')
            ->whereHas('stock', fn ($q) => $q->whereIn('category', ['forex', 'commodity'])->where('is_active', true));

        $performance = [
            'total_signals' => (clone $forexBase)->count(),
            'strong_buys' => (clone $forexBase)->where('signal_type', 'STRONG BUY')->count(),
            'buys' => (clone $forexBase)->where('signal_type', 'BUY')->count(),
            'sells' => (clone $forexBase)->where('signal_type', 'SELL')->count(),
            'strong_sells' => (clone $forexBase)->where('signal_type', 'STRONG SELL')->count(),
            'neutrals' => (clone $forexBase)->where('signal_type', 'NEUTRAL')->count(),
            'avg_confidence' => round((clone $forexBase)->avg('confidence_score') ?: 0, 1),
        ];

        return view('signals.forex', compact('signals', 'performance'));
    }
}
