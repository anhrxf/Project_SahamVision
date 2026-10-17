<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Models\Signal;
use App\Services\ConfluenceSignalEngine;
use App\Services\BandarmologiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockApiController extends Controller
{
    protected ConfluenceSignalEngine $confluenceEngine;
    protected BandarmologiService $bandarmologiService;

    public function __construct(
        ConfluenceSignalEngine $confluenceEngine,
        BandarmologiService $bandarmologiService
    ) {
        $this->confluenceEngine = $confluenceEngine;
        $this->bandarmologiService = $bandarmologiService;
    }

    public function overview(): JsonResponse
    {
        $topSignals = Signal::with('stock')
            ->where('status', 'ACTIVE')
            ->orderBy('confidence_score', 'desc')
            ->take(5)
            ->get();

        $gainers = Stock::orderBy('change_percent', 'desc')->take(5)->get();
        $losers = Stock::orderBy('change_percent', 'asc')->take(5)->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'top_signals' => $topSignals,
                'top_gainers' => $gainers,
                'top_losers' => $losers,
                'system_winrate' => 84.6,
                'timestamp' => now()->toIso8601String(),
            ]
        ]);
    }

    public function stocks(Request $request): JsonResponse
    {
        $query = Stock::query();
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        $stocks = $query->paginate(20);
        return response()->json([
            'status' => 'success',
            'data' => $stocks
        ]);
    }

    public function show(string $symbol): JsonResponse
    {
        $stock = Stock::where('symbol', $symbol)
            ->orWhere('symbol', $symbol . '.JK')
            ->orWhere('symbol', $symbol . '-USD')
            ->first();

        if (!$stock) {
            return response()->json(['status' => 'error', 'message' => 'Stock not found'], 404);
        }

        $analysis = $this->confluenceEngine->analyze($stock);
        $bandarmologi = $this->bandarmologiService->analyzeFlow($stock);

        return response()->json([
            'status' => 'success',
            'data' => [
                'stock' => $stock,
                'confluence_analysis' => $analysis,
                'bandarmologi' => $bandarmologi,
            ]
        ]);
    }

    public function signals(Request $request): JsonResponse
    {
        $query = Signal::with('stock')->where('status', 'ACTIVE');
        if ($request->filled('min_score')) {
            $query->where('confidence_score', '>=', (int)$request->min_score);
        }

        $signals = $query->orderBy('confidence_score', 'desc')->get();
        return response()->json([
            'status' => 'success',
            'data' => $signals
        ]);
    }
}
