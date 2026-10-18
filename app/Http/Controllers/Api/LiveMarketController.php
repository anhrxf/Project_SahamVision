<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HistoricalPrice;
use App\Models\Stock;
use App\Services\MarketStatusService;
use App\Services\OrderBookProvider;
use App\Services\StockDataService;
use App\Services\TwelveDataService;
use App\Services\YahooFinanceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LiveMarketController extends Controller
{
    protected StockDataService $stockService;

    protected TwelveDataService $tdService;

    protected YahooFinanceService $yahooService;

    public function __construct(
        StockDataService $stockService,
        TwelveDataService $tdService,
        YahooFinanceService $yahooService,
    ) {
        $this->stockService = $stockService;
        $this->tdService = $tdService;
        $this->yahooService = $yahooService;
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
                if (! empty($trimmed)) {
                    $expandedSymbols[] = $trimmed;
                    $expandedSymbols[] = $trimmed.'.JK';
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
            if (! empty($batchQuotes)) {
                $stocksToUpdate = Stock::whereIn('symbol', array_keys($batchQuotes))->get()->keyBy('symbol');
                foreach ($activeSymbols as $sym) {
                    $q = $batchQuotes[$sym] ?? null;
                    if ($q && $q['price'] > 0) {
                        $stockObj = $stocksToUpdate->get($sym);
                        if ($stockObj && $stockObj->data_source !== 'verified') {
                            $close = (float) $q['price'];
                            $prev = (float) ($q['prev_close'] ?: $close);
                            $stockObj->update([
                                'current_price' => $close,
                                'previous_close' => $prev,
                                'change_price' => round($close - $prev, 2),
                                'change_percent' => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                                'day_high' => (float) $q['high'],
                                'day_low' => (float) $q['low'],
                                'volume' => (int) $q['volume'],
                                'data_source' => 'delayed',
                            ]);
                        }
                    }
                }
            }
        }

        $stocks = $query->take(100)->get()->map(function ($s) {
            return [
                'symbol' => $s->clean_symbol,
                'full_symbol' => $s->symbol,
                'name' => $s->name,
                'category' => $s->category,
                'sector' => $s->sector,
                'price' => (float) $s->current_price,
                'formatted_price' => $s->formatted_price,
                'change_price' => (float) $s->change_price,
                'change_percent' => (float) $s->change_percent,
                'volume' => (int) $s->volume,
                'day_high' => (float) $s->day_high,
                'day_low' => (float) $s->day_low,
                'foreign_net_flow' => (float) $s->foreign_net_flow,
                'accuracy' => (int) $s->accuracy_rating,
                'data_source' => $s->data_source ?? 'simulated',
            ];
        });

        return response()->json([
            'status' => 'success',
            'timestamp' => now()->toIso8601String(),
            'twelvedata_live' => $this->tdService->isConfigured(),
            'data' => $stocks,
        ]);
    }

    /**
     * Ambil quote satu saham dari Yahoo Finance (delayed) atau database.
     * GET /api/v1/quote/{symbol}
     * Fallback ke data DB jika Yahoo Finance gagal.
     */
    public function liveQuote(string $symbol): JsonResponse
    {
        $sym = strtoupper($symbol);
        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym.'.JK')
            ->orWhere('symbol', $sym.'-USD')
            ->orWhere('provider_symbol', $sym)
            ->first();

        $fullSymbol = $stock?->provider_symbol ?? $stock?->symbol ?? $sym;

        // Coba Yahoo Finance untuk saham BEI / Komoditas / Kripto
        $quote = $this->yahooService->getQuote($fullSymbol);

        if ($quote && $quote['price'] > 0) {
            $close = (float) $quote['price'];
            $prev = (float) ($quote['prev_close'] ?: $close);
            $formattedPrice = ($stock?->currency ?? 'IDR') === 'IDR'
                ? 'Rp '.number_format($close, 0, ',', '.')
                : '$'.number_format($close, 2);

            // Perbarui DB jika data_source bukan 'verified'
            if ($stock && $stock->data_source !== 'verified') {
                $stock->update([
                    'current_price' => $close,
                    'previous_close' => $prev,
                    'change_price' => round($close - $prev, 2),
                    'change_percent' => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                    'day_high' => (float) $quote['high'],
                    'day_low' => (float) $quote['low'],
                    'volume' => (int) $quote['volume'],
                    'data_source' => 'delayed',
                ]);
            }

            return response()->json([
                'status' => 'success',
                'symbol' => $stock?->clean_symbol ?? $sym,
                'data_source' => 'delayed',
                'source_label' => 'Tertunda ~15 mnt',
                'price' => $close,
                'formatted_price' => $formattedPrice,
                'change_price' => round($close - $prev, 2),
                'change_percent' => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                'day_open' => (float) $quote['open'],
                'day_high' => (float) $quote['high'],
                'day_low' => (float) $quote['low'],
                'volume' => (int) $quote['volume'],
                'data' => $quote,
            ]);
        }

        // Fallback: data dari DB
        if (! $stock) {
            return response()->json(['status' => 'error', 'message' => 'Saham tidak ditemukan'], 404);
        }

        return response()->json([
            'status' => 'success',
            'symbol' => $stock->clean_symbol,
            'data_source' => $stock->data_source ?? 'simulated',
            'source_label' => 'Simulasi (Yahoo Finance tidak tersedia)',
            'price' => (float) $stock->current_price,
            'formatted_price' => $stock->formatted_price,
            'change_price' => (float) $stock->change_price,
            'change_percent' => (float) $stock->change_percent,
            'day_open' => (float) ($stock->previous_close ?: $stock->current_price),
            'day_high' => (float) $stock->day_high,
            'day_low' => (float) $stock->day_low,
            'volume' => (int) $stock->volume,
            'data' => [
                'price' => (float) $stock->current_price,
                'change' => (float) $stock->change_price,
                'pct' => (float) $stock->change_percent,
                'open' => (float) ($stock->previous_close ?: $stock->current_price),
                'high' => (float) $stock->day_high,
                'low' => (float) $stock->day_low,
                'prev_close' => (float) $stock->previous_close,
                'volume' => (int) $stock->volume,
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
            ->orWhere('symbol', $sym.'.JK')
            ->orWhere('symbol', $sym.'-USD')
            ->first();

        if (! $stock) {
            return response()->json(['status' => 'error', 'message' => 'Stock not found'], 404);
        }

        $ob = $provider->getOrderBook($stock);

        return response()->json([
            'status' => 'success',
            'symbol' => $stock->clean_symbol,
            'price' => (float) $stock->current_price,
            'formatted_price' => $stock->formatted_price,
            'change_price' => (float) $stock->change_price,
            'change_percent' => (float) $stock->change_percent,
            'data_source' => $ob['data_source'] ?? $stock->data_source ?? 'simulated',
            'badge_label' => $ob['badge_label'] ?? 'Simulasi',
            'market_open' => $ob['market_open'] ?? config('market.market_open', false),
            'updated_at' => $ob['updated_at'] ?? now()->format('H:i:s'),
            'bids' => $ob['bids'],
            'offers' => $ob['offers'],
            'total_bid_lot' => $ob['total_bid_lot'],
            'total_offer_lot' => $ob['total_offer_lot'],
            'bid_pressure_percent' => $ob['bid_pressure_percent'],
            'offer_pressure_percent' => $ob['offer_pressure_percent'],
            'orderbook_status' => $ob['status'],
            'data' => $ob,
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
            'data' => $trades,
        ]);
    }

    /**
     * Data market breadth dari config/market.php — satu sumber kebenaran
     */
    public function marketBreadth(): JsonResponse
    {
        $ihsg = config('market.ihsg');
        $fx = config('market.usdidr');

        return response()->json([
            'status' => 'success',
            'ihsg' => [
                'price' => $ihsg['close'],
                'change' => $ihsg['change'],
                'change_percent' => $ihsg['pct'],
                'prev_close' => $ihsg['prev_close'],
                'open' => $ihsg['open'],
                'high' => $ihsg['high'],
                'low' => $ihsg['low'],
                'turnover' => $ihsg['turnover_display'],
                'volume' => $ihsg['volume_display'],
                'market_cap' => $ihsg['market_cap_display'],
                'foreign_net' => $ihsg['foreign_flow_display'],
                'foreign_ytd' => $ihsg['foreign_ytd_display'],
                'advances' => $ihsg['breadth_up'],
                'declines' => $ihsg['breadth_down'],
                'unchanged' => $ihsg['breadth_unchanged'],
                'session' => config('market.session'),
                'market_open' => config('market.market_open'),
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
        $qWithSlash = strlen($qNoSlash) === 6 ? substr($qNoSlash, 0, 3).'/'.substr($qNoSlash, 3, 3) : $q;

        // Bucket 1: kode persis sama (symbol atau provider_symbol)
        $exact = Stock::where('is_active', true)
            ->where(function ($w) use ($q, $qNoSlash, $qWithSlash) {
                $w->where('symbol', $q)
                    ->orWhere('symbol', $q.'.JK')
                    ->orWhere('symbol', $qNoSlash)
                    ->orWhere('provider_symbol', $q)
                    ->orWhere('provider_symbol', $qWithSlash);
            })
            ->limit(8)->get();

        // Bucket 2: kode diawali q atau qNoSlash
        $startsWith = Stock::where('is_active', true)
            ->where(function ($w) use ($q, $qNoSlash, $qWithSlash) {
                $w->where('symbol', 'like', $q.'%')
                    ->orWhere('symbol', 'like', $qNoSlash.'%')
                    ->orWhere('provider_symbol', 'like', $q.'%')
                    ->orWhere('provider_symbol', 'like', $qWithSlash.'%');
            })
            ->whereNotIn('id', $exact->pluck('id'))
            ->limit(8)->get();

        // Bucket 3: kata dalam nama diawali q (bukan substring di tengah kata seperti American untuk MERI)
        $nameMatches = Stock::where('is_active', true)
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', $q.'%')
                    ->orWhere('name', 'like', '% '.$q.'%');
            })
            ->whereNotIn('id', $exact->pluck('id')->merge($startsWith->pluck('id')))
            ->limit(8)->get();

        $results = $exact->concat($startsWith)->concat($nameMatches)->unique('id');

        $data = $results->take(8)->map(function ($s) {
            $isForexOrComm = in_array($s->category, ['forex', 'commodity']);

            return [
                'symbol' => $s->clean_symbol,
                'full_symbol' => $s->symbol,
                'provider_symbol' => $s->provider_symbol,
                'name' => $s->name,
                'category' => $s->category,
                'type_badge' => $isForexOrComm ? 'Forex' : 'Saham',
                'board' => $s->board,
                'currency_group' => $s->currency_group,
                'price' => (float) $s->current_price,
                'formatted_price' => $s->formatted_price,
                'change_price' => (float) $s->change_price,
                'change_percent' => (float) $s->change_percent,
                'data_source' => $s->data_source,
            ];
        });

        return response()->json([
            'status' => 'success',
            'query' => $q,
            'count' => $data->count(),
            'data' => $data->values(),
        ]);
    }

    /**
     * Sparklines data penutupan harian (22 titik) untuk watchlist
     * GET /api/v1/sparklines?symbols=A.JK,B.JK&range=1M
     * Maksimal 50 simbol per permintaan. Cache 5 menit.
     */
    public function sparklines(Request $request): JsonResponse
    {
        $symbolsParam = $request->query('symbols', '');
        if (empty(trim($symbolsParam))) {
            return response()->json(['status' => 'error', 'message' => 'Parameter symbols wajib diisi'], 422);
        }

        $symbols = array_values(array_filter(array_map('trim', explode(',', $symbolsParam))));
        if (count($symbols) > 50) {
            return response()->json(['status' => 'error', 'message' => 'Maksimal 50 simbol per permintaan'], 422);
        }

        $range = $request->query('range', '1M');
        $cacheKey = 'sparklines_'.md5(implode(',', $symbols).'_'.$range);

        $data = Cache::remember($cacheKey, 300, function () use ($symbols) {
            $expandedSymbols = [];
            foreach ($symbols as $s) {
                $clean = strtoupper(str_replace(['.JK', '-USD'], '', $s));
                $expandedSymbols[] = $s;
                $expandedSymbols[] = $clean;
                $expandedSymbols[] = $clean.'.JK';
            }

            $stocks = Stock::whereIn('symbol', array_unique($expandedSymbols))
                ->get()
                ->keyBy(fn ($st) => $st->clean_symbol);

            $result = [];
            foreach ($symbols as $rawSym) {
                $clean = strtoupper(str_replace(['.JK', '-USD'], '', $rawSym));
                $stock = $stocks->get($clean);

                $points = [];
                $direction = 'neutral';
                $changePercent = 0.0;

                if ($stock) {
                    $changePercent = (float) $stock->change_percent;

                    // 1. Coba ambil dari Yahoo Finance jika ada
                    $fullSym = $stock->provider_symbol ?? $stock->symbol ?? ($clean.'.JK');
                    $yfCandles = $this->yahooService->getCandles($fullSym, '1D');
                    if (count($yfCandles) >= 5) {
                        $sliced = array_slice($yfCandles, -22);
                        $points = array_values(array_map(fn ($c) => (float) $c['close'], $sliced));
                    } else {
                        // 2. Ambil 22 penutupan terakhir dari historical_prices DB
                        $dbPrices = HistoricalPrice::where('stock_id', $stock->id)
                            ->where('timeframe', '1d')
                            ->orderBy('date', 'desc')
                            ->take(22)
                            ->get();

                        if ($dbPrices->count() >= 5) {
                            $points = $dbPrices->reverse()->pluck('close')->map(fn ($v) => (float) $v)->values()->toArray();
                        } else {
                            // 3. Fallback ke deterministik candle generator dari stockService
                            $apiCandles = $this->stockService->getCandlesForApi($stock, '1D');
                            $sliced = array_slice($apiCandles, -22);
                            $points = array_values(array_map(fn ($c) => (float) $c['close'], $sliced));
                        }
                    }

                    $direction = $stock->change_percent >= 0 ? 'up' : 'down';
                } elseif ($clean === 'IHSG' || $clean === '^JKSE') {
                    $yfCandles = $this->yahooService->getCandles('^JKSE', '1D');
                    if (count($yfCandles) >= 5) {
                        $sliced = array_slice($yfCandles, -22);
                        $points = array_values(array_map(fn ($c) => (float) $c['close'], $sliced));
                    } else {
                        $ihsg = config('market.ihsg', []);
                        $stockObj = new Stock([
                            'symbol' => 'IHSG',
                            'name' => 'IHSG',
                            'current_price' => $ihsg['close'] ?? 5185.10,
                            'previous_close' => $ihsg['prev_close'] ?? 5863.78,
                            'change_price' => $ihsg['change'] ?? -678.67,
                            'change_percent' => $ihsg['pct'] ?? -11.57,
                        ]);
                        $stockObj->exists = false;
                        $apiCandles = $this->stockService->getCandlesForApi($stockObj, '1D');
                        $sliced = array_slice($apiCandles, -22);
                        $points = array_values(array_map(fn ($c) => (float) $c['close'], $sliced));
                    }
                    $changePercent = (float) (config('market.ihsg.pct', -11.57));
                    $direction = $changePercent >= 0 ? 'up' : 'down';
                } else {
                    // Simbol tidak terdaftar di DB, coba langsung ke Yahoo Finance
                    $yfCandles = $this->yahooService->getCandles($rawSym, '1D');
                    if (count($yfCandles) >= 5) {
                        $sliced = array_slice($yfCandles, -22);
                        $points = array_values(array_map(fn ($c) => (float) $c['close'], $sliced));
                        $firstClose = $points[0] ?? 0;
                        $lastClose = end($points) ?: 0;
                        $changePercent = $firstClose > 0 ? round(($lastClose - $firstClose) / $firstClose * 100, 2) : 0;
                        $direction = $changePercent >= 0 ? 'up' : 'down';
                    }
                }

                // Jika masih kosong atau nilainya datar (semua elemen bernilai sama):
                // Buat trajektori kurva realistis berdasarkan seed simbol, jangan pernah kembalikan garis datar!
                if (empty($points) || count(array_unique($points)) <= 1) {
                    $baseVal = (float) ($stock?->current_price ?: 1000);
                    $seed = crc32($clean.'_sparkline');
                    mt_srand($seed);
                    $points = [];
                    $cur = $baseVal * (1 - ($changePercent / 100));
                    for ($step = 0; $step < 22; $step++) {
                        $drift = ($changePercent / 22) / 100 * $baseVal;
                        $noise = (mt_rand(-50, 50) / 1000) * $baseVal;
                        $cur = max(1, $cur + $drift + $noise);
                        $points[] = round($cur, 2);
                    }
                    $points[21] = $baseVal; // Selalu akhiri di harga terakhir
                }

                if ($direction === 'neutral') {
                    $direction = $changePercent >= 0 ? 'up' : 'down';
                }

                $entry = [
                    'symbol' => $clean,
                    'full_symbol' => $stock?->symbol ?? ($clean.'.JK'),
                    'points' => $points,
                    'direction' => $direction,
                    'change_percent' => $changePercent,
                ];

                $result[$rawSym] = $entry;
                $result[$clean] = $entry;
            }

            return $result;
        });

        return response()->json($data);
    }

    /**
     * Market Movers: gainers, losers, volume, value
     * GET /api/v1/market-movers?type=gainers|losers|volume|value&limit=20&board=
     * Cache 30 detik.
     */
    public function marketMovers(Request $request): JsonResponse
    {
        $type = strtolower($request->query('type', 'gainers'));
        if (! in_array($type, ['gainers', 'losers', 'volume', 'value'], true)) {
            $type = 'gainers';
        }

        $limit = min(100, max(1, (int) $request->query('limit', 20)));
        $board = trim($request->query('board', ''));

        $cacheKey = "market_movers_{$type}_{$limit}_".($board !== '' ? $board : 'all');

        $data = Cache::remember($cacheKey, 30, function () use ($type, $limit, $board) {
            // Live sync batch quotes untuk saham teratas jika bukan lingkungan testing
            if (! app()->environment('testing')) {
                try {
                    Cache::remember('market_movers_live_sync', 45, function () {
                        $topSymbols = Stock::where('is_active', true)
                            ->where('category', 'idx')
                            ->where('data_source', '!=', 'verified')
                            ->orderByDesc('volume')
                            ->take(30)
                            ->pluck('symbol')
                            ->toArray();

                        if (! empty($topSymbols)) {
                            $batch = $this->yahooService->getBatchQuotes($topSymbols, 45);
                            if (! empty($batch)) {
                                $stocks = Stock::whereIn('symbol', array_keys($batch))->get()->keyBy('symbol');
                                foreach ($batch as $sym => $q) {
                                    $st = $stocks->get($sym);
                                    if ($st && $st->data_source !== 'verified' && ! empty($q['price']) && $q['price'] > 0) {
                                        $close = (float) $q['price'];
                                        $prev = (float) ($q['prev_close'] ?: $close);
                                        $st->update([
                                            'current_price' => $close,
                                            'previous_close' => $prev,
                                            'change_price' => round($close - $prev, 2),
                                            'change_percent' => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                                            'day_high' => (float) $q['high'],
                                            'day_low' => (float) $q['low'],
                                            'volume' => (int) $q['volume'],
                                            'data_source' => 'delayed',
                                        ]);
                                    }
                                }
                            }
                        }

                        return true;
                    });
                } catch (\Throwable $e) {
                    // Fallback to database
                }
            }

            $query = Stock::where('is_active', true)->where('category', 'idx');

            if ($board !== '' && ! in_array(strtolower($board), ['all', 'semua'], true)) {
                $query->where('board', $board);
            }

            if ($type === 'gainers') {
                $query->where('change_percent', '>', 0)->orderByDesc('change_percent');
            } elseif ($type === 'losers') {
                $query->where('change_percent', '<', 0)->orderBy('change_percent', 'asc');
            } elseif ($type === 'volume') {
                $query->where('volume', '>', 0)->orderByDesc('volume');
            } elseif ($type === 'value') {
                $query->where('volume', '>', 0)->orderByRaw('(current_price * volume) DESC');
            }

            $stocks = $query->take($limit)->get();

            $items = [];
            foreach ($stocks as $idx => $s) {
                $val = (float) ($s->current_price * $s->volume);

                $isAra = false;
                $isArb = false;
                if ($s->current_price < 200) {
                    if ($s->change_percent >= 34.0) {
                        $isAra = true;
                    }
                } elseif ($s->current_price <= 5000) {
                    if ($s->change_percent >= 24.0) {
                        $isAra = true;
                    }
                } else {
                    if ($s->change_percent >= 19.0) {
                        $isAra = true;
                    }
                }
                if ($s->change_percent <= -14.0) {
                    $isArb = true;
                }

                $items[] = [
                    'rank' => $idx + 1,
                    'symbol' => $s->clean_symbol,
                    'full_symbol' => $s->symbol,
                    'name' => $s->name,
                    'price' => (float) $s->current_price,
                    'formatted_price' => number_format($s->current_price, 0, ',', '.'),
                    'change' => (float) $s->change_price,
                    'change_percent' => (float) $s->change_percent,
                    'volume' => (int) $s->volume,
                    'formatted_volume' => $this->formatNumberShort((int) $s->volume),
                    'volume_formatted' => $this->formatNumberShort((int) $s->volume),
                    'value' => $val,
                    'formatted_value' => $this->formatCurrencyShort($val),
                    'value_formatted' => $this->formatCurrencyShort($val),
                    'board' => $s->board ?? 'Utama',
                    'data_source' => $s->data_source ?? 'simulated',
                    'source_label' => match ($s->data_source) {
                        'verified' => 'Terverifikasi',
                        'delayed' => 'Tertunda ~15 mnt',
                        'estimate' => 'Estimasi',
                        default => 'Simulasi',
                    },
                    'is_ara' => $isAra,
                    'is_arb' => $isArb,
                    'flag_ara_arb' => $isAra ? 'ARA' : ($isArb ? 'ARB' : null),
                ];
            }

            return $items;
        });

        $hasSimulated = collect($data)->contains(fn ($item) => ($item['data_source'] ?? '') === 'simulated');

        return response()->json([
            'status' => 'success',
            'type' => $type,
            'limit' => $limit,
            'count' => count($data),
            'has_simulated' => $hasSimulated,
            'disclaimer' => $hasSimulated ? 'Sebagian data simulasi' : null,
            'data' => $data,
        ]);
    }

    /**
     * Candle OHLCV — sumber: Yahoo Finance (delayed) → DB → deterministik
     * GET /api/v1/candles/{symbol}?tf=1D|1W|1M|3M|1Y
     * GET /api/v1/candles?symbol=xxx&tf=1D|1W|1M|3M|1Y
     */
    public function candles(Request $request, ?string $symbol = null): JsonResponse
    {
        $raw = $symbol ?: $request->get('symbol', 'IHSG');
        $sym = strtoupper(trim(urldecode((string) $raw)));
        $tf = strtoupper($request->get('tf', '1D'));
        $marketStatus = MarketStatusService::getStatus();

        // 1. IHSG
        if ($sym === 'IHSG' || $sym === '^JKSE') {
            if ($tf === '1D') {
                // Sesi intraday 5 menit
                if ($marketStatus->isOpen) {
                    $yfCandles = $this->yahooService->getCandles('^JKSE', '5M');
                    if (count($yfCandles) >= 5) {
                        return response()->json([
                            'status' => 'success',
                            'symbol' => 'IHSG',
                            'tf' => '1D',
                            'session_date' => now()->format('Y-m-d'),
                            'session' => config('market.session'),
                            'data_source' => 'delayed',
                            'source_label' => 'Tertunda ~15 mnt',
                            'data' => $yfCandles,
                            'candles' => $yfCandles,
                        ]);
                    }
                }

                // Jika pasar tutup atau Yahoo kosong/gagal: kembalikan sesi perdagangan terakhir (Jumat 16 Okt 2026)
                $intraday = $this->generateIhsgIntradaySession('2026-10-16');

                return response()->json([
                    'status' => 'success',
                    'symbol' => 'IHSG',
                    'tf' => '1D',
                    'session_date' => '2026-10-16',
                    'session' => 'Penutupan 16 Okt 2026',
                    'data_source' => 'simulated',
                    'source_label' => 'Simulasi',
                    'data' => $intraday,
                    'candles' => $intraday,
                ]);
            }

            // Timeframe lain (1W, 1M, 3M, 1Y) tetap harian
            $sliceCount = match ($tf) {
                '1W' => 7,
                '1M' => 30,
                '3M' => 90,
                '1Y' => 250,
                default => 250,
            };

            $yfCandles = $this->yahooService->getCandles('^JKSE', '1D');
            if (count($yfCandles) >= 20) {
                $sliced = array_values(array_slice($yfCandles, -$sliceCount));

                return response()->json([
                    'status' => 'success',
                    'symbol' => 'IHSG',
                    'tf' => $tf,
                    'session' => config('market.session'),
                    'data_source' => 'delayed',
                    'source_label' => 'Tertunda ~15 mnt',
                    'data' => $sliced,
                    'candles' => $sliced,
                ]);
            }

            // Fallback deterministik harian IHSG
            $ihsg = config('market.ihsg', []);
            $stock = new Stock([
                'symbol' => 'IHSG',
                'name' => 'IHSG',
                'current_price' => $ihsg['close'] ?? 5185.10,
                'previous_close' => $ihsg['prev_close'] ?? 5863.78,
                'change_price' => $ihsg['change'] ?? -678.67,
                'change_percent' => $ihsg['pct'] ?? -11.57,
                'day_open' => $ihsg['open'] ?? 5863.78,
                'day_high' => $ihsg['high'] ?? 5865.00,
                'day_low' => $ihsg['low'] ?? 5170.00,
                'volume' => 0,
                'data_source' => 'verified',
            ]);
            $stock->exists = false;
            $allDaily = $this->stockService->getCandlesForApi($stock, '1D');
            $slicedDaily = array_values(array_slice($allDaily, -$sliceCount));

            return response()->json([
                'status' => 'success',
                'symbol' => 'IHSG',
                'tf' => $tf,
                'session' => config('market.session'),
                'data_source' => 'simulated',
                'source_label' => 'Simulasi',
                'data' => $slicedDaily,
                'candles' => $slicedDaily,
            ]);
        }

        // 2. Saham / Pair lain
        $stock = Stock::where('symbol', $sym)
            ->orWhere('symbol', $sym.'.JK')
            ->orWhere('symbol', $sym.'-USD')
            ->orWhere('provider_symbol', $sym)
            ->first();

        if (! $stock) {
            return response()->json(['status' => 'error', 'message' => 'Saham tidak ditemukan'], 404);
        }

        $sliceCount = match ($tf) {
            '1W' => 7,
            '1M' => 30,
            '3M' => 90,
            '1Y' => 250,
            default => 250,
        };

        // Coba Yahoo Finance dulu
        $yfCandles = $this->yahooService->getCandles($stock->symbol, $tf === '1D' ? '1D' : $tf);
        if (count($yfCandles) >= 20) {
            $slicedYf = $tf === '1D' ? $yfCandles : array_values(array_slice($yfCandles, -$sliceCount));

            return response()->json([
                'status' => 'success',
                'symbol' => $stock->clean_symbol,
                'tf' => $tf,
                'session' => config('market.session'),
                'data_source' => 'delayed',
                'source_label' => 'Tertunda ~15 mnt',
                'data' => $slicedYf,
                'candles' => $slicedYf,
            ]);
        }

        // Fallback: DB atau deterministik
        $candles = $this->stockService->getCandlesForApi($stock, '1D');
        $slicedFallback = array_values(array_slice($candles, -$sliceCount));

        return response()->json([
            'status' => 'success',
            'symbol' => $stock->clean_symbol,
            'tf' => $tf,
            'session' => config('market.session'),
            'data_source' => 'simulated',
            'source_label' => 'Simulasi',
            'data' => $slicedFallback,
            'candles' => $slicedFallback,
        ]);
    }

    private function generateIhsgIntradaySession(string $date = '2026-10-16'): array
    {
        $startPrice = 5863.78;
        $endPrice = 5185.10;
        $timeSlots = [];

        // Sesi I: 09:00 - 11:30 (step 5 menit)
        $cur = Carbon::createFromFormat('Y-m-d H:i', "{$date} 09:00", 'Asia/Jakarta');
        $end1 = Carbon::createFromFormat('Y-m-d H:i', "{$date} 11:30", 'Asia/Jakarta');
        while ($cur <= $end1) {
            $timeSlots[] = $cur->copy();
            $cur->addMinutes(5);
        }

        // Sesi II: 14:00 - 15:50 (step 5 menit)
        $cur = Carbon::createFromFormat('Y-m-d H:i', "{$date} 14:00", 'Asia/Jakarta');
        $end2 = Carbon::createFromFormat('Y-m-d H:i', "{$date} 15:50", 'Asia/Jakarta');
        while ($cur <= $end2) {
            $timeSlots[] = $cur->copy();
            $cur->addMinutes(5);
        }

        $totalSlots = count($timeSlots);
        $candles = [];
        $price = $startPrice;

        foreach ($timeSlots as $idx => $slot) {
            $t = $slot->timestamp;
            $progress = $idx / max(1, $totalSlots - 1);
            $target = $startPrice + ($endPrice - $startPrice) * $progress;
            $wave = sin($idx * 0.4) * 15;
            $close = $idx === $totalSlots - 1 ? $endPrice : round($target + $wave, 2);
            $open = round($price, 2);
            $high = round(max($open, $close) + abs(sin($idx * 0.7) * 8), 2);
            $low = round(min($open, $close) - abs(cos($idx * 0.5) * 8), 2);
            $vol = 50_000_000 + (int) (abs(sin($idx)) * 120_000_000);

            $candles[] = [
                'time' => $t,
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'volume' => $vol,
            ];
            $price = $close;
        }

        return $candles;
    }

    private function formatNumberShort(float|int $num): string
    {
        if ($num >= 1_000_000_000) {
            return number_format($num / 1_000_000_000, 2, ',', '.').'B';
        }
        if ($num >= 1_000_000) {
            return number_format($num / 1_000_000, 2, ',', '.').'M';
        }
        if ($num >= 1_000) {
            return number_format($num / 1_000, 1, ',', '.').'K';
        }

        return number_format($num, 0, ',', '.');
    }

    private function formatCurrencyShort(float $val): string
    {
        if ($val >= 1_000_000_000_000) {
            return 'Rp '.number_format($val / 1_000_000_000_000, 2, ',', '.').' T';
        }
        if ($val >= 1_000_000_000) {
            return 'Rp '.number_format($val / 1_000_000_000, 2, ',', '.').' M';
        }
        if ($val >= 1_000_000) {
            return 'Rp '.number_format($val / 1_000_000, 2, ',', '.').' Jt';
        }

        return 'Rp '.number_format($val, 0, ',', '.');
    }
}
