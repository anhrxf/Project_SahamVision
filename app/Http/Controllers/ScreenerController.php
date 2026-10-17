<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Signal;
use App\Services\ConfluenceSignalEngine;
use Illuminate\Http\Request;

class ScreenerController extends Controller
{
    protected ConfluenceSignalEngine $confluenceEngine;

    public function __construct(ConfluenceSignalEngine $confluenceEngine)
    {
        $this->confluenceEngine = $confluenceEngine;
    }

    public function index(Request $request)
    {
        $preset = $request->get('preset', 'ALL');
        $category = $request->get('category', 'all');

        $query = Stock::with('latestSignal')->where('is_active', true);

        if ($category !== 'all') {
            $query->where('category', $category);
        }

        // Apply Presets
        if ($preset === 'GOLDEN_CROSS') {
            $query->whereHas('latestSignal', function ($q) {
                $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
            });
        } elseif ($preset === 'RSI_OVERSOLD') {
            // Rebound candidates
            $query->whereHas('latestSignal', function ($q) {
                $q->whereIn('signal_type', ['STRONG BUY', 'BUY'])
                  ->where('confidence_score', '>=', 75);
            });
        } elseif ($preset === 'BANDAR_ACCUMULATION') {
            $query->where('foreign_net_flow', '>', 10000000000); // Net Buy > 10M
        } elseif ($preset === 'HIGH_ACCURACY') {
            $query->where('accuracy_rating', '>=', 85)
                  ->whereHas('latestSignal', function ($q) {
                      $q->whereIn('signal_type', ['STRONG BUY', 'BUY']);
                  });
        }

        $stocks = $query->orderBy('accuracy_rating', 'desc')->get();

        return view('screener.index', compact('stocks', 'preset', 'category'));
    }
}
