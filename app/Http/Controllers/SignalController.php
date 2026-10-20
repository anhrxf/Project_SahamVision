<?php

namespace App\Http\Controllers;

use App\Models\Signal;
use App\Services\ConfluenceSignalEngine;
use App\Services\MarketDataManager;
use Illuminate\Http\Request;

class SignalController extends Controller
{
    public function __construct(
        protected MarketDataManager $marketManager,
        protected ConfluenceSignalEngine $confluenceEngine,
    ) {}

    public function index(Request $request)
    {
        // Halaman sinyal saham: HANYA saham IDX aktif yang TIDAK disuspend
        $query = Signal::with('stock')
            ->where('status', 'ACTIVE')
            ->whereHas('stock', function ($q) {
                $q->where('category', 'idx')
                    ->notSuspended();
            });

        // Filter tipe sinyal: Default tampilkan HANYA saham yang sangat direkomendasikan (STRONG BUY & BUY)
        $filterType = $request->get('type');
        if (empty($filterType) || $filterType === 'recommended') {
            $query->whereIn('signal_type', ['STRONG BUY', 'BUY']);
        } elseif ($filterType !== 'all') {
            $query->where('signal_type', $filterType);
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
                if (! $signal->stock) {
                    continue;
                }
                $sym = $signal->stock->symbol;
                $priceChanged = false;

                if (isset($quotes[$sym]) && ! empty($quotes[$sym]['data'])) {
                    $q = $quotes[$sym]['data'];
                    $newPrice = (float) ($q['price'] ?? 0);
                    if ($newPrice > 0 && abs($newPrice - (float) $signal->stock->current_price) > 0.01) {
                        $signal->stock->current_price = $newPrice;
                        $signal->stock->change_price = (float) ($q['change'] ?? $signal->stock->change_price);
                        $signal->stock->change_percent = (float) ($q['pct'] ?? $signal->stock->change_percent);
                        $signal->stock->data_source = $quotes[$sym]['source'] === 'yahoo' ? 'delayed' : ($quotes[$sym]['source'] === 'goapi' ? 'verified' : $signal->stock->data_source);
                        $signal->stock->save();
                        $priceChanged = true;
                    }
                }

                // If signal was never synced or out of sync with current price, recalculate so signals and charts are 100% identical
                $isOutOfSync = in_array($signal->signal_type, ['BUY', 'STRONG BUY']) && abs((float) $signal->entry_price - (float) $signal->stock->current_price) > 0.01;
                $isStale = ! $signal->generated_at || $signal->generated_at->diffInHours(now()) >= 4;

                if ($priceChanged || $isOutOfSync || $isStale) {
                    try {
                        $analysis = $this->confluenceEngine->analyze($signal->stock);
                        $signal->update([
                            'signal_type' => $analysis['signal_type'],
                            'confidence_score' => $analysis['confidence_score'],
                            'entry_price' => $analysis['entry_price'],
                            'stop_loss' => $analysis['stop_loss'],
                            'take_profit_1' => $analysis['take_profit_1'],
                            'take_profit_2' => $analysis['take_profit_2'],
                            'take_profit_3' => $analysis['take_profit_3'],
                            'risk_reward_ratio' => $analysis['risk_reward_ratio'],
                            'notes' => $analysis['notes'] ?? $analysis['rationale'] ?? '',
                            'status' => 'ACTIVE',
                            'generated_at' => now(),
                        ]);
                        $signal->refresh();
                    } catch (\Throwable $e) {
                        // Keep existing signal if analysis fails
                    }
                }
            }
        }

        // Calculate Signal Metrics — IDX only, exclude suspended stocks strictly
        $idxSignalBase = Signal::where('status', 'ACTIVE')
            ->whereHas('stock', fn ($q) => $q->where('category', 'idx')->notSuspended());

        $totalSignals = (clone $idxSignalBase)->count();
        $strongBuyCount = (clone $idxSignalBase)->where('signal_type', 'STRONG BUY')->count();
        $buyCount = (clone $idxSignalBase)->where('signal_type', 'BUY')->count();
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

        // Batch-sync live quotes for paginated forex pairs
        $symbols = $signals->getCollection()
            ->pluck('stock.symbol')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        if (! empty($symbols)) {
            $quotes = $this->marketManager->getBatchQuotes($symbols);
            foreach ($signals as $signal) {
                if (! $signal->stock) {
                    continue;
                }
                $sym = $signal->stock->symbol;
                if (isset($quotes[$sym]) && ! empty($quotes[$sym]['data'])) {
                    $q = $quotes[$sym]['data'];
                    $signal->stock->current_price = (float) ($q['price'] ?? $signal->stock->current_price);
                    $signal->stock->change_price = (float) ($q['change'] ?? $signal->stock->change_price);
                    $signal->stock->change_percent = (float) ($q['pct'] ?? $signal->stock->change_percent);
                    $signal->stock->data_source = $quotes[$sym]['source'] ?? $signal->stock->data_source;
                }
            }
        }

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
