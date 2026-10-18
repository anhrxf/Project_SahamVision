<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Services\MarketDataManager;
use App\Services\MarketStatusService;
use App\Services\OrderBookProvider;
use App\Services\StockDataService;
use App\Services\TwelveDataService;
use App\Services\YahooFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveMarketController extends Controller
{
    public function __construct(
        protected MarketDataManager $marketManager,
        protected StockDataService $stockService,
        protected TwelveDataService $tdService,
        protected YahooFinanceService $yahooService,
    ) {}

    /**
     * Ambil quotes dari DB / live gateway.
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
            if (! empty($activeSymbols)) {
                $this->marketManager->getBatchQuotes($activeSymbols);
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
                'data_source' => $s->data_source ?? 'db',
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
     * Ambil quote satu saham melalui MarketDataManager single gateway.
     */
    public function liveQuote(string $symbol): JsonResponse
    {
        $quoteEnvelope = $this->marketManager->getQuote($symbol);
        $quote = $quoteEnvelope['data'] ?? null;

        if ($quote && ! empty($quote['price']) && $quote['price'] > 0) {
            $price = (float) $quote['price'];
            $prev = (float) ($quote['prev_close'] ?: $price);
            $change = (float) ($quote['change'] ?? round($price - $prev, 2));
            $pct = (float) ($quote['pct'] ?? ($prev > 0 ? round(($change / $prev) * 100, 2) : 0));

            return response()->json([
                'status' => 'success',
                'symbol' => $this->marketManager->cleanSymbol($symbol),
                'data_source' => $quoteEnvelope['source'],
                'source_label' => match ($quoteEnvelope['source']) {
                    'yahoo' => 'Yahoo Finance (Tertunda ~15 mnt)',
                    'goapi' => 'GoAPI IDX Realtime',
                    'db' => 'Database Pasar',
                    default => 'Pasar Saham'
                },
                'as_of' => $quoteEnvelope['as_of'],
                'stale' => $quoteEnvelope['stale'],
                'price' => $price,
                'formatted_price' => 'Rp '.number_format($price, 0, ',', '.'),
                'change_price' => $change,
                'change_percent' => $pct,
                'day_open' => (float) ($quote['open'] ?? $prev),
                'day_high' => (float) ($quote['high'] ?? $price),
                'day_low' => (float) ($quote['low'] ?? $price),
                'volume' => (int) ($quote['volume'] ?? 0),
                'data' => $quote,
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Saham tidak ditemukan atau data pasar belum tersedia',
        ], 404);
    }

    /**
     * Live dynamic orderbook via OrderBookProvider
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
            'data_source' => $ob['data_source'] ?? 'none',
            'badge_label' => $ob['badge_label'] ?? 'Tidak tersedia',
            'market_open' => $ob['market_open'] ?? MarketStatusService::isOpen(),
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
     * Running trades asli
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
     * Market breadth langsung dari MarketDataManager
     */
    public function marketBreadth(): JsonResponse
    {
        $breadthEnvelope = $this->marketManager->getMarketBreadth();
        $breadth = $breadthEnvelope['data'] ?? [];

        return response()->json([
            'status' => 'success',
            'data_source' => $breadthEnvelope['source'] ?? 'db',
            'as_of' => $breadthEnvelope['as_of'] ?? now()->toIso8601String(),
            'ihsg' => $breadth['ihsg'] ?? [],
            'usdidr' => $breadth['usdidr'] ?? ['price' => 16350, 'change' => 0],
        ]);
    }

    /**
     * Pencarian emiten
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

        // Bucket 1: kode persis sama
        $exact = Stock::where('is_active', true)
            ->where(function ($w) use ($q, $qNoSlash, $qWithSlash) {
                $w->where('symbol', $q)
                    ->orWhere('symbol', $q.'.JK')
                    ->orWhere('symbol', $qNoSlash)
                    ->orWhere('provider_symbol', $q)
                    ->orWhere('provider_symbol', $qWithSlash);
            })
            ->limit(8)->get();

        // Bucket 2: kode diawali q
        $startsWith = Stock::where('is_active', true)
            ->where(function ($w) use ($q, $qNoSlash, $qWithSlash) {
                $w->where('symbol', 'like', $q.'%')
                    ->orWhere('symbol', 'like', $qNoSlash.'%')
                    ->orWhere('provider_symbol', 'like', $q.'%')
                    ->orWhere('provider_symbol', 'like', $qWithSlash.'%');
            })
            ->whereNotIn('id', $exact->pluck('id'))
            ->limit(8)->get();

        // Bucket 3: kata dalam nama diawali q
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
     * Sparklines intraday 1D 5m atau daily untuk watchlist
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

        $range = (string) $request->query('range', '1D');

        $result = [];
        foreach ($symbols as $rawSym) {
            $clean = $this->marketManager->cleanSymbol($rawSym);
            $sparkEnvelope = $this->marketManager->getSparkline($clean, $range);
            $sData = $sparkEnvelope['data'] ?? [];

            $points = $sData['points'] ?? [];
            $prevClose = (float) ($sData['prev_close'] ?? 0);
            $lastPrice = (float) ($sData['last_price'] ?? 0);
            $changePct = $prevClose > 0 ? round((($lastPrice - $prevClose) / $prevClose) * 100, 2) : 0;
            $direction = $lastPrice >= $prevClose ? 'up' : 'down';

            $entry = [
                'symbol' => $clean,
                'full_symbol' => $rawSym,
                'points' => $points,
                'svg_points' => $sData['svg_points'] ?? '',
                'baseline_y' => $sData['baseline_y'] ?? 12.0,
                'timeline' => $sData['timeline'] ?? [],
                'prev_close' => $prevClose,
                'last_price' => $lastPrice,
                'direction' => $direction,
                'change_percent' => $changePct,
                'color' => $direction === 'up' ? '#089981' : '#F23645',
                'data_source' => $sparkEnvelope['source'] ?? 'none',
            ];

            $result[$rawSym] = $entry;
            $result[$clean] = $entry;
        }

        return response()->json($result);
    }

    /**
     * Market Movers (Gainers, Losers, Volume, Value)
     */
    public function marketMovers(Request $request): JsonResponse
    {
        $type = strtolower($request->query('type', 'gainers'));
        if (! in_array($type, ['gainers', 'losers', 'volume', 'value'], true)) {
            $type = 'gainers';
        }

        $limit = min(100, max(1, (int) $request->query('limit', 20)));
        $board = trim($request->query('board', ''));
        $minPrice = $request->filled('min_price') ? (float) $request->query('min_price') : null;
        $maxPrice = $request->filled('max_price') ? (float) $request->query('max_price') : null;
        $minVolume = $request->filled('min_volume') ? (int) $request->query('min_volume') : null;

        $envelope = $this->marketManager->getMarketMovers($type, $limit, $board, $minPrice, $maxPrice, $minVolume);
        $candidates = $envelope['data'] ?? [];

        $items = [];
        foreach ($candidates as $idx => $c) {
            $price = (float) ($c['price'] ?? 0);
            $pct = (float) ($c['pct'] ?? 0);
            $vol = (int) ($c['volume'] ?? 0);
            $val = (float) ($c['value'] ?? ($price * $vol));

            $isAra = $c['is_ara'] ?? false;
            $isArb = $c['is_arb'] ?? false;
            if (! isset($c['is_ara'])) {
                $boardName = $c['board'] ?? 'Utama';
                $isAksel = in_array($boardName, ['Akselerasi', 'Pemantauan Khusus'], true);
                if ($isAksel) {
                    if ($pct >= 9.5) {
                        $isAra = true;
                    }
                    if ($pct <= -9.5) {
                        $isArb = true;
                    }
                } elseif ($price < 200) {
                    if ($pct >= 34.0) {
                        $isAra = true;
                    }
                    if ($pct <= -34.0) {
                        $isArb = true;
                    }
                } elseif ($price <= 5000) {
                    if ($pct >= 24.0) {
                        $isAra = true;
                    }
                    if ($pct <= -24.0) {
                        $isArb = true;
                    }
                } else {
                    if ($pct >= 19.0) {
                        $isAra = true;
                    }
                    if ($pct <= -19.0) {
                        $isArb = true;
                    }
                }
            }

            $items[] = [
                'rank' => $idx + 1,
                'symbol' => $c['symbol'],
                'full_symbol' => $c['symbol'].'.JK',
                'name' => $c['name'],
                'price' => $price,
                'formatted_price' => number_format($price, 0, ',', '.'),
                'change' => (float) ($c['change'] ?? 0),
                'change_percent' => $pct,
                'volume' => $vol,
                'formatted_volume' => $this->formatNumberShort($vol),
                'volume_formatted' => $this->formatNumberShort($vol),
                'value' => $val,
                'formatted_value' => $this->formatCurrencyShort($val),
                'value_formatted' => $this->formatCurrencyShort($val),
                'board' => $c['board'] ?? 'Utama',
                'data_source' => $c['source'] ?? $envelope['source'],
                'source_label' => match ($c['source'] ?? $envelope['source']) {
                    'goapi' => 'GoAPI Realtime',
                    'goapi+yahoo' => 'GoAPI + Yahoo',
                    'yahoo' => 'Yahoo Finance',
                    default => 'Database Pasar'
                },
                'is_ara' => $isAra,
                'is_arb' => $isArb,
                'flag_ara_arb' => $isAra ? 'ARA' : ($isArb ? 'ARB' : null),
                'sparkline_svg' => $c['sparkline_svg'] ?? '',
                'sparkline_baseline_y' => $c['sparkline_baseline_y'] ?? 12.0,
            ];
        }

        return response()->json([
            'status' => 'success',
            'type' => $type,
            'limit' => $limit,
            'count' => count($items),
            'source' => $envelope['source'],
            'as_of' => $envelope['as_of'],
            'has_simulated' => false,
            'disclaimer' => null,
            'data' => $items,
        ]);
    }

    /**
     * Candle OHLCV melalui MarketDataManager
     */
    public function candles(Request $request, ?string $symbol = null): JsonResponse
    {
        $raw = $symbol ?: $request->get('symbol', 'IHSG');
        $sym = strtoupper(trim(urldecode((string) $raw)));
        $tf = strtoupper($request->get('tf', '1D'));

        $isIhsg = in_array($sym, ['IHSG', '^JKSE', 'COMPOSITE'], true);
        $targetSymbol = $isIhsg ? '^JKSE' : $sym;

        if (in_array($tf, ['5M', '15M', '1H'], true)) {
            $mappedTf = strtolower($tf);
            $envelope = $this->marketManager->getCandles($targetSymbol, $mappedTf);
            if (empty($envelope['data'])) {
                $envelope = $this->marketManager->getCandles($targetSymbol, '1D');
            }
        } elseif ($tf === '1D') {
            // Intraday 5m untuk 1D view, fallback ke harian jika bursa tutup / belum ada data intraday
            $envelope = $this->marketManager->getCandles($targetSymbol, '5m');
            if (empty($envelope['data'])) {
                $envelope = $this->marketManager->getCandles($targetSymbol, '1D');
            }
        } else {
            $sliceCount = match ($tf) {
                '1W' => 7,
                '1M' => 30,
                '3M' => 90,
                '1Y' => 250,
                default => 250,
            };

            $envelope = $this->marketManager->getCandles($targetSymbol, '1D');
            if (! empty($envelope['data']) && count($envelope['data']) > $sliceCount) {
                $envelope['data'] = array_values(array_slice($envelope['data'], -$sliceCount));
            }
        }

        return response()->json([
            'status' => 'success',
            'symbol' => $isIhsg ? 'IHSG' : $this->marketManager->cleanSymbol($sym),
            'tf' => $tf,
            'data_source' => $envelope['source'],
            'source_label' => match ($envelope['source']) {
                'yahoo' => 'Yahoo Finance',
                'goapi' => 'GoAPI Realtime',
                'db+yahoo' => 'Dataset Historis + Yahoo',
                'db' => 'Database Pasar',
                default => 'Tidak tersedia'
            },
            'as_of' => $envelope['as_of'],
            'stale' => $envelope['stale'],
            'data' => $envelope['data'],
            'candles' => $envelope['data'],
        ]);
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
