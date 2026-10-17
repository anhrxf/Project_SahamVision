<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Services\StockDataService;
use App\Services\TwelveDataService;
use App\Services\YahooFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveMarketController extends Controller
{
    protected StockDataService   $stockService;
    protected TwelveDataService  $tdService;
    protected YahooFinanceService $yahooService;

    public function __construct(
        StockDataService   $stockService,
        TwelveDataService  $tdService,
        YahooFinanceService $yahooService,
    ) {
        $this->stockService  = $stockService;
        $this->tdService     = $tdService;
        $this->yahooService  = $yahooService;
    }

    /**
     * Ambil quotes dari DB (yang bisa sudah di-sync dari Twelve Data).
     * Data_source: 'live' = dari Twelve Data, 'simulated' = deterministik, 'verified' = config
     */
    public function quotes(Request $request): JsonResponse
    {
        $symbols = $request->filled('symbols') ? explode(',', $request->symbols) : null;

        $query = Stock::where('is_active', true);
        if ($symbols) {
            $expandedSymbols = [];
            foreach ($symbols as $s) {
                $trimmed = trim($s);
                if (!empty($trimmed)) {
                    $expandedSymbols[] = $trimmed;
                    $expandedSymbols[] = $trimmed . '.JK';
                }
            }
            $query->whereIn('symbol', array_unique($expandedSymbols));
        }

        if ($request->filled('search')) {
            $q = trim($request->search);
            $query->where(function ($w) use ($q) {
                $w->where('symbol', 'like', "%{$q}%")
                  ->orWhere('name', 'like', "%{$q}%")
                  ->orWhere('sector', 'like', "%{$q}%");
            });
        }

        if ($request->boolean('live') && $symbols) {
            $activeSymbols = (clone $query)->pluck('symbol')->toArray();
            $batchQuotes = $this->yahooService->getBatchQuotes($activeSymbols);
            foreach ($activeSymbols as $sym) {
                $q = $batchQuotes[$sym] ?? null;
                if ($q && $q['price'] > 0) {
                    $stockObj = Stock::where('symbol', $sym)->first();
                    if ($stockObj && $stockObj->data_source !== 'verified') {
                        $close = (float) $q['price'];
                        $prev  = (float) ($q['prev_close'] ?: $close);
                        $stockObj->update([
                            'current_price'   => $close,
                            'previous_close'  => $prev,
                            'change_price'    => round($close - $prev, 2),
                            'change_percent'  => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                            'day_high'        => (float) $q['high'],
                            'day_low'         => (float) $q['low'],
                            'volume'          => (int) $q['volume'],
                            'data_source'     => 'live',
                        ]);
                    }
                }
            }
        }

        $stocks = $query->take(100)->get()->map(function ($s) {
            return [
                'symbol'          => $s->clean_symbol,
                'full_symbol'     => $s->symbol,
                'name'            => $s->name,
                'category'        => $s->category,
                'sector'          => $s->sector,
                'price'           => (float) $s->current_price,
                'formatted_price' => $s->formatted_price,
                'change_price'    => (float) $s->change_price,
                'change_percent'  => (float) $s->change_percent,
                'volume'          => (int) $s->volume,
                'day_high'        => (float) $s->day_high,
                'day_low'         => (float) $s->day_low,
                'foreign_net_flow'=> (float) $s->foreign_net_flow,
                'accuracy'        => (int) $s->accuracy_rating,
                'data_source'     => $s->data_source ?? 'simulated',
            ];
        });

        return response()->json([
            'status'          => 'success',
            'timestamp'       => now()->toIso8601String(),
            'twelvedata_live' => $this->tdService->isConfigured(),
            'data'            => $stocks,
        ]);
    }

    /**
     * Ambil quote live satu saham dari Yahoo Finance.
     * GET /api/v1/quote/{symbol}
     * Fallback ke data DB jika Yahoo Finance gagal.
     */
    public function liveQuote(string $symbol): JsonResponse
    {
        $sym   = strtoupper($symbol);
        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym . '.JK')
            ->orWhere('symbol', $sym . '-USD')
            ->first();

        $fullSymbol = $stock?->symbol ?? $sym;

        // Coba Yahoo Finance untuk saham BEI / Komoditas / Kripto
        $quote = $this->yahooService->getQuote($fullSymbol);

        if ($quote && $quote['price'] > 0) {
            $close = (float) $quote['price'];
            $prev  = (float) ($quote['prev_close'] ?: $close);
            $formattedPrice = ($stock?->currency ?? 'IDR') === 'IDR'
                ? 'Rp ' . number_format($close, 0, ',', '.')
                : '$' . number_format($close, 2);

            // Perbarui DB jika data_source bukan 'verified'
            if ($stock && $stock->data_source !== 'verified') {
                $stock->update([
                    'current_price'   => $close,
                    'previous_close'  => $prev,
                    'change_price'    => round($close - $prev, 2),
                    'change_percent'  => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                    'day_high'        => (float) $quote['high'],
                    'day_low'         => (float) $quote['low'],
                    'volume'          => (int) $quote['volume'],
                    'data_source'     => 'live',
                ]);
            }

            return response()->json([
                'status'          => 'success',
                'symbol'          => $stock?->clean_symbol ?? $sym,
                'data_source'     => 'live',
                'source_label'    => 'Yahoo Finance (delay ~15 mnt)',
                'price'           => $close,
                'formatted_price' => $formattedPrice,
                'change_price'    => round($close - $prev, 2),
                'change_percent'  => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                'day_open'        => (float) $quote['open'],
                'day_high'        => (float) $quote['high'],
                'day_low'         => (float) $quote['low'],
                'volume'          => (int) $quote['volume'],
                'data'            => $quote,
            ]);
        }

        // Fallback: data dari DB
        if (! $stock) {
            return response()->json(['status' => 'error', 'message' => 'Saham tidak ditemukan'], 404);
        }

        return response()->json([
            'status'          => 'success',
            'symbol'          => $stock->clean_symbol,
            'data_source'     => $stock->data_source ?? 'simulated',
            'source_label'    => 'Simulasi (Yahoo Finance tidak tersedia)',
            'price'           => (float) $stock->current_price,
            'formatted_price' => $stock->formatted_price,
            'change_price'    => (float) $stock->change_price,
            'change_percent'  => (float) $stock->change_percent,
            'day_open'        => (float) ($stock->previous_close ?: $stock->current_price),
            'day_high'        => (float) $stock->day_high,
            'day_low'         => (float) $stock->day_low,
            'volume'          => (int)   $stock->volume,
            'data'            => [
                'price'      => (float) $stock->current_price,
                'change'     => (float) $stock->change_price,
                'pct'        => (float) $stock->change_percent,
                'open'       => (float) ($stock->previous_close ?: $stock->current_price),
                'high'       => (float) $stock->day_high,
                'low'        => (float) $stock->day_low,
                'prev_close' => (float) $stock->previous_close,
                'volume'     => (int)   $stock->volume,
            ],
        ]);
    }

    /**
     * Get live dynamic 10-level orderbook for a symbol
     */
    public function orderbook(string $symbol): JsonResponse
    {
        $sym = strtoupper(trim($symbol));
        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym . '.JK')
            ->orWhere('symbol', $sym . '-USD')
            ->first();

        if (!$stock) {
            return response()->json(['status' => 'error', 'message' => 'Stock not found'], 404);
        }

        $ob = $this->stockService->generateOrderbook($stock);

        return response()->json([
            'status'          => 'success',
            'symbol'          => $stock->clean_symbol,
            'price'           => (float) $stock->current_price,
            'formatted_price' => $stock->formatted_price,
            'change_price'    => (float) $stock->change_price,
            'change_percent'  => (float) $stock->change_percent,
            'data'            => $ob,
        ]);
    }

    /**
     * Get live running trades
     */
    public function runningTrades(): JsonResponse
    {
        $trades = $this->stockService->getRunningTrades();
        return response()->json([
            'status' => 'success',
            'data' => $trades
        ]);
    }

    /**
     * Data market breadth dari config/market.php — satu sumber kebenaran
     */
    public function marketBreadth(): JsonResponse
    {
        $ihsg = config('market.ihsg');
        $fx   = config('market.usdidr');

        return response()->json([
            'status' => 'success',
            'ihsg'   => [
                'price'          => $ihsg['close'],
                'change'         => $ihsg['change'],
                'change_percent' => $ihsg['pct'],
                'prev_close'     => $ihsg['prev_close'],
                'open'           => $ihsg['open'],
                'high'           => $ihsg['high'],
                'low'            => $ihsg['low'],
                'turnover'       => $ihsg['turnover_display'],
                'volume'         => $ihsg['volume_display'],
                'market_cap'     => $ihsg['market_cap_display'],
                'foreign_net'    => $ihsg['foreign_flow_display'],
                'foreign_ytd'    => $ihsg['foreign_ytd_display'],
                'advances'       => $ihsg['breadth_up'],
                'declines'       => $ihsg['breadth_down'],
                'unchanged'      => $ihsg['breadth_unchanged'],
                'session'        => config('market.session'),
                'market_open'    => config('market.market_open'),
            ],
            'usdidr' => $fx,
        ]);
    }

    /**
     * Pencarian emiten: prioritas kode persis > awalan kode > nama mengandung > fuzzy (levenshtein)
     * GET /api/v1/search?q=xxx   max 8 hasil, tidak peka huruf besar-kecil
     */
    public function search(Request $request): JsonResponse
    {
        $q = strtoupper(trim($request->get('q', '')));

        if (strlen($q) < 1) {
            return response()->json(['status' => 'success', 'data' => []]);
        }

        // Cache daftar simbol aktif 1 jam untuk fuzzy matching
        $allSymbols = \Illuminate\Support\Facades\Cache::remember('search_symbols_cache', 3600, function () {
            return Stock::where('is_active', true)->pluck('symbol')->toArray();
        });

        $qLower = strtolower($q);

        // Bucket 1: kode persis sama (symbol = KODE.JK atau KODE)
        $exact = Stock::where('is_active', true)
            ->where(function ($w) use ($q) {
                $w->where('symbol', strtoupper($q))
                  ->orWhere('symbol', strtoupper($q) . '.JK');
            })
            ->limit(8)->get();

        // Bucket 2: kode diawali q
        $startsWith = Stock::where('is_active', true)
            ->where('symbol', 'like', $q . '%')
            ->whereNotIn('id', $exact->pluck('id'))
            ->limit(8)->get();

        // Bucket 3: nama mengandung q
        $nameContains = Stock::where('is_active', true)
            ->where('name', 'like', '%' . $q . '%')
            ->whereNotIn('id', $exact->pluck('id')->merge($startsWith->pluck('id')))
            ->limit(8)->get();

        $results = $exact->concat($startsWith)->concat($nameContains)->unique('id');

        // Bucket 4: fuzzy (levenshtein <= 1 pada kode) jika hasil masih < 8
        if ($results->count() < 8) {
            $existingIds = $results->pluck('id')->toArray();
            $fuzzySymbols = array_filter($allSymbols, function ($sym) use ($qLower) {
                $code = strtolower(str_replace('.JK', '', $sym));
                return levenshtein($qLower, $code) <= 1;
            });
            if (count($fuzzySymbols) > 0) {
                $fuzzyStocks = Stock::where('is_active', true)
                    ->whereIn('symbol', $fuzzySymbols)
                    ->whereNotIn('id', $existingIds)
                    ->limit(8 - $results->count())->get();
                $results = $results->concat($fuzzyStocks);
            }
        }

        $data = $results->take(8)->map(function ($s) {
            return [
                'symbol'          => $s->clean_symbol,
                'full_symbol'     => $s->symbol,
                'name'            => $s->name,
                'category'        => $s->category,
                'board'           => $s->board,
                'price'           => (float) $s->current_price,
                'formatted_price' => $s->formatted_price,
                'change_price'    => (float) $s->change_price,
                'change_percent'  => (float) $s->change_percent,
                'data_source'     => $s->data_source,
            ];
        });

        return response()->json([
            'status' => 'success',
            'query'  => $q,
            'count'  => $data->count(),
            'data'   => $data->values(),
        ]);
    }

    /**
     * Candle OHLCV — sumber: Yahoo Finance (live) → DB → deterministik
     * GET /api/v1/candles/{symbol}?tf=1D|1W|1M
     */
    public function candles(string $symbol, Request $request): JsonResponse
    {
        $sym = strtoupper($symbol);
        $tf  = $request->get('tf', '1D');

        // IHSG: coba Yahoo Finance (^JKSE) dulu
        if ($sym === 'IHSG') {
            $yfCandles = $this->yahooService->getCandles('IHSG', $tf);

            if (count($yfCandles) >= 50) {
                return response()->json([
                    'status'       => 'success',
                    'symbol'       => 'IHSG',
                    'tf'           => $tf,
                    'session'      => config('market.session'),
                    'data_source'  => 'live',
                    'source_label' => 'Yahoo Finance',
                    'data'         => $yfCandles,
                ]);
            }

            // Fallback deterministik IHSG
            $ihsg  = config('market.ihsg');
            $stock = new Stock([
                'symbol'         => 'IHSG',
                'name'           => 'IHSG',
                'current_price'  => $ihsg['close'],
                'previous_close' => $ihsg['prev_close'],
                'change_price'   => $ihsg['change'],
                'change_percent' => $ihsg['pct'],
                'day_open'       => $ihsg['open'],
                'day_high'       => $ihsg['high'],
                'day_low'        => $ihsg['low'],
                'volume'         => 0,
                'data_source'    => 'verified',
            ]);
            $stock->exists = false;

            return response()->json([
                'status'       => 'success',
                'symbol'       => 'IHSG',
                'tf'           => $tf,
                'session'      => config('market.session'),
                'data_source'  => 'simulated',
                'source_label' => 'Deterministik',
                'data'         => $this->stockService->getCandlesForApi($stock, $tf),
            ]);
        }

        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym . '.JK')
            ->orWhere('symbol', $sym . '-USD')
            ->first();

        if (! $stock) {
            return response()->json(['status' => 'error', 'message' => 'Saham tidak ditemukan'], 404);
        }

        // Coba Yahoo Finance dulu
        $yfCandles = $this->yahooService->getCandles($stock->symbol, $tf);

        if (count($yfCandles) >= 20) {
            return response()->json([
                'status'       => 'success',
                'symbol'       => $stock->clean_symbol,
                'tf'           => $tf,
                'session'      => config('market.session'),
                'data_source'  => 'live',
                'source_label' => 'Yahoo Finance',
                'data'         => $yfCandles,
            ]);
        }

        // Fallback: DB atau deterministik
        $candles = $this->stockService->getCandlesForApi($stock, $tf);

        return response()->json([
            'status'       => 'success',
            'symbol'       => $stock->clean_symbol,
            'tf'           => $tf,
            'session'      => config('market.session'),
            'data_source'  => 'simulated',
            'source_label' => 'Deterministik',
            'data'         => $candles,
        ]);
    }
}
