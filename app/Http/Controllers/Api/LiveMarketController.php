<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Services\StockDataService;
use App\Services\TwelveDataService;
use App\Services\YahooFinanceService;
use App\Services\OrderBookProvider;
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
            if (!empty($batchQuotes)) {
                $stocksToUpdate = Stock::whereIn('symbol', array_keys($batchQuotes))->get()->keyBy('symbol');
                foreach ($activeSymbols as $sym) {
                    $q = $batchQuotes[$sym] ?? null;
                    if ($q && $q['price'] > 0) {
                        $stockObj = $stocksToUpdate->get($sym);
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
                                'data_source'     => 'delayed',
                            ]);
                        }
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
     * Ambil quote satu saham dari Yahoo Finance (delayed) atau database.
     * GET /api/v1/quote/{symbol}
     * Fallback ke data DB jika Yahoo Finance gagal.
     */
    public function liveQuote(string $symbol): JsonResponse
    {
        $sym   = strtoupper($symbol);
        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym . '.JK')
            ->orWhere('symbol', $sym . '-USD')
            ->orWhere('provider_symbol', $sym)
            ->first();

        $fullSymbol = $stock?->provider_symbol ?? $stock?->symbol ?? $sym;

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
                    'data_source'     => 'delayed',
                ]);
            }

            return response()->json([
                'status'          => 'success',
                'symbol'          => $stock?->clean_symbol ?? $sym,
                'data_source'     => 'delayed',
                'source_label'    => 'Tertunda ~15 mnt',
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
     * Get live dynamic orderbook for a symbol via OrderBookProvider
     */
    public function orderbook(string $symbol, OrderBookProvider $provider): JsonResponse
    {
        $sym = strtoupper(trim($symbol));
        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym . '.JK')
            ->orWhere('symbol', $sym . '-USD')
            ->first();

        if (!$stock) {
            return response()->json(['status' => 'error', 'message' => 'Stock not found'], 404);
        }

        $ob = $provider->getOrderBook($stock);

        return response()->json([
            'status'                 => 'success',
            'symbol'                 => $stock->clean_symbol,
            'price'                  => (float) $stock->current_price,
            'formatted_price'        => $stock->formatted_price,
            'change_price'           => (float) $stock->change_price,
            'change_percent'         => (float) $stock->change_percent,
            'data_source'            => $ob['data_source'] ?? $stock->data_source ?? 'simulated',
            'badge_label'            => $ob['badge_label'] ?? 'Simulasi',
            'market_open'            => $ob['market_open'] ?? config('market.market_open', false),
            'updated_at'             => $ob['updated_at'] ?? now()->format('H:i:s'),
            'bids'                   => $ob['bids'],
            'offers'                 => $ob['offers'],
            'total_bid_lot'          => $ob['total_bid_lot'],
            'total_offer_lot'        => $ob['total_offer_lot'],
            'bid_pressure_percent'   => $ob['bid_pressure_percent'],
            'offer_pressure_percent' => $ob['offer_pressure_percent'],
            'orderbook_status'       => $ob['status'],
            'data'                   => $ob,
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
        $rawQ = trim($request->get('q', ''));
        if (strlen($rawQ) < 1) {
            return response()->json(['status' => 'success', 'data' => []]);
        }

        $q = strtoupper($rawQ);
        $qNoSlash = str_replace(['/', '-', ' '], '', $q);
        $qWithSlash = strlen($qNoSlash) === 6 ? substr($qNoSlash, 0, 3) . '/' . substr($qNoSlash, 3, 3) : $q;

        // Bucket 1: kode persis sama (symbol atau provider_symbol)
        $exact = Stock::where('is_active', true)
            ->where(function ($w) use ($q, $qNoSlash, $qWithSlash) {
                $w->where('symbol', $q)
                  ->orWhere('symbol', $q . '.JK')
                  ->orWhere('symbol', $qNoSlash)
                  ->orWhere('provider_symbol', $q)
                  ->orWhere('provider_symbol', $qWithSlash);
            })
            ->limit(8)->get();

        // Bucket 2: kode diawali q atau qNoSlash
        $startsWith = Stock::where('is_active', true)
            ->where(function ($w) use ($q, $qNoSlash, $qWithSlash) {
                $w->where('symbol', 'like', $q . '%')
                  ->orWhere('symbol', 'like', $qNoSlash . '%')
                  ->orWhere('provider_symbol', 'like', $q . '%')
                  ->orWhere('provider_symbol', 'like', $qWithSlash . '%');
            })
            ->whereNotIn('id', $exact->pluck('id'))
            ->limit(8)->get();

        // Bucket 3: kata dalam nama diawali q (bukan substring di tengah kata seperti American untuk MERI)
        $nameMatches = Stock::where('is_active', true)
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', $q . '%')
                  ->orWhere('name', 'like', '% ' . $q . '%');
            })
            ->whereNotIn('id', $exact->pluck('id')->merge($startsWith->pluck('id')))
            ->limit(8)->get();

        $results = $exact->concat($startsWith)->concat($nameMatches)->unique('id');

        $data = $results->take(8)->map(function ($s) {
            $isForexOrComm = in_array($s->category, ['forex', 'commodity']);
            return [
                'symbol'          => $s->clean_symbol,
                'full_symbol'     => $s->symbol,
                'provider_symbol' => $s->provider_symbol,
                'name'            => $s->name,
                'category'        => $s->category,
                'type_badge'      => $isForexOrComm ? 'Forex' : 'Saham',
                'board'           => $s->board,
                'currency_group'  => $s->currency_group,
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
