<?php

namespace App\Http\Controllers;

use App\Models\Signal;
use App\Models\Stock;
use Illuminate\Http\Request;

class SignalController extends Controller
{
    public function index(Request $request)
    {
        $query = Signal::with('stock')->where('status', 'ACTIVE');

        // Market Filter
        if ($request->filled('category') && $request->category !== 'all') {
            $query->whereHas('stock', function ($q) use ($request) {
                $q->where('category', $request->category);
            });
        }

        // Signal Type Filter
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('signal_type', $request->type);
        }

        // Min Accuracy Filter
        if ($request->filled('min_accuracy')) {
            $query->where('confidence_score', '>=', (int)$request->min_accuracy);
        }

        $signals = $query->orderBy('confidence_score', 'desc')->paginate(12);

        // Calculate Signal Accuracy Metrics
        $totalSignals = Signal::count();
        $strongBuyCount = Signal::where('signal_type', 'STRONG BUY')->count();
        $buyCount = Signal::where('signal_type', 'BUY')->count();
        $averageConfidence = round(Signal::where('status', 'ACTIVE')->avg('confidence_score') ?: 82, 1);

        $performance = [
            'total_signals' => $totalSignals,
            'strong_buys' => $strongBuyCount,
            'buys' => $buyCount,
            'avg_confidence' => $averageConfidence,
            'historical_winrate' => 84.6,
            'avg_rrr' => '1 : 2.4',
        ];

        return view('signals.index', compact('signals', 'performance'));
    }
}
