<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Signal;
use App\Models\Stock;
use App\Services\BandarmologiService;
use App\Services\ConfluenceSignalEngine;
use App\Services\StockDataService;
use App\Services\YahooFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class StockApiController extends Controller
{
    protected ConfluenceSignalEngine $confluenceEngine;

    protected BandarmologiService $bandarmologiService;

    protected StockDataService $stockService;

    protected YahooFinanceService $yahooService;

    public function __construct(
        ConfluenceSignalEngine $confluenceEngine,
        BandarmologiService $bandarmologiService,
        StockDataService $stockService,
        YahooFinanceService $yahooService
    ) {
        $this->confluenceEngine = $confluenceEngine;
        $this->bandarmologiService = $bandarmologiService;
        $this->stockService = $stockService;
        $this->yahooService = $yahooService;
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
            ],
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
            'data' => $stocks,
        ]);
    }

    public function show(string $symbol): JsonResponse
    {
        $stock = Stock::where('symbol', $symbol)
            ->orWhere('symbol', $symbol.'.JK')
            ->orWhere('symbol', $symbol.'-USD')
            ->first();

        if (! $stock) {
            return response()->json(['status' => 'error', 'message' => 'Stock not found'], 404);
        }

        $cacheKey = 'api_stock_show_'.md5($stock->symbol);
        $payload = Cache::remember($cacheKey, 60, function () use ($stock) {
            $candleData = [];
            $yfCandles = $this->yahooService->getCandles($stock->symbol, '1D');
            if (count($yfCandles) >= 30) {
                $candleData = $yfCandles;
            } else {
                $historical = $stock->historicalPrices()->orderBy('date', 'asc')->take(120)->get();
                if ($historical->isNotEmpty() && $historical->count() >= 30) {
                    $candleData = $historical->map(function ($p) {
                        return [
                            'time' => $p->date->format('Y-m-d'),
                            'open' => (float) $p->open,
                            'high' => (float) $p->high,
                            'low' => (float) $p->low,
                            'close' => (float) $p->close,
                            'volume' => (int) $p->volume,
                        ];
                    })->toArray();
                } else {
                    $candleData = $this->stockService->getCandlesForApi($stock, '1D');
                }
            }

            $analysis = $this->confluenceEngine->analyze($stock, $candleData);
            $bandarmologi = $this->bandarmologiService->analyzeFlow($stock, $candleData);

            return [
                'stock' => $stock,
                'analysis' => $analysis,
                'confluence_analysis' => $analysis,
                'bandarmologi' => $bandarmologi,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $payload,
        ]);
    }

    public function signals(Request $request): JsonResponse
    {
        $query = Signal::with('stock')->where('status', 'ACTIVE');
        if ($request->filled('min_score')) {
            $query->where('confidence_score', '>=', (int) $request->min_score);
        }

        $signals = $query->orderBy('confidence_score', 'desc')->get();

        return response()->json([
            'status' => 'success',
            'data' => $signals,
        ]);
    }
}
