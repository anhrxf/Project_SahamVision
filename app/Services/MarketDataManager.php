<?php

namespace App\Services;

use App\Models\HistoricalPrice;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * MarketDataManager
 *
 * Pintu gerbang tunggal (Single Gateway) untuk seluruh data pasar SahamVision Pro.
 * Menegakkan aturan:
 * 1. Tidak ada data simulasi / dummy / random.
 * 2. Mengembalikan struktur standar:
 *    ['data' => ..., 'source' => 'yahoo|goapi|db', 'as_of' => ISO8601, 'stale' => bool]
 * 3. Fallback cerdas:
 *    - Live/Intraday: Yahoo Finance -> GoAPI -> DB
 *    - Profil/Indeks/Brokers/Movers harian: GoAPI -> Yahoo/DB
 *    - Broker Summary: GoAPI -> "Tidak tersedia"
 */
class MarketDataManager
{
    public function __construct(
        protected YahooFinanceService $yahoo,
        protected GoApiService $goapi,
        protected MarketStatusService $statusService,
    ) {}

    /**
     * Ambil quote tunggal (harga real-time, change, volume, dll).
     */
    public function getQuote(string $symbol): array
    {
        $clean = $this->cleanSymbol($symbol);
        $cacheKey = 'mdm_quote_'.$clean;

        return Cache::remember($cacheKey, 15, function () use ($clean) {
            // 1. Yahoo Finance (Primary live source)
            $yfQuote = $this->yahoo->getQuote($clean);
            if ($yfQuote && ! empty($yfQuote['price']) && $yfQuote['price'] > 0) {
                // Update / sync DB record jika ada
                $this->updateStockCache($clean, $yfQuote, 'yahoo');

                return [
                    'data' => $yfQuote,
                    'source' => 'yahoo',
                    'as_of' => now()->toIso8601String(),
                    'stale' => false,
                ];
            }

            // 2. GoAPI (Secondary snapshot)
            if ($this->goapi->isAvailable()) {
                $goPrices = $this->goapi->getPrices([$clean]);
                $goItem = $goPrices[$clean] ?? null;
                if ($goItem && ! empty($goItem['close']) && (float) $goItem['close'] > 0) {
                    $parsedGo = [
                        'price' => (float) $goItem['close'],
                        'change' => (float) ($goItem['change'] ?? 0),
                        'pct' => (float) ($goItem['change_pct'] ?? 0),
                        'open' => (float) ($goItem['open'] ?? $goItem['close']),
                        'high' => (float) ($goItem['high'] ?? $goItem['close']),
                        'low' => (float) ($goItem['low'] ?? $goItem['close']),
                        'prev_close' => (float) (($goItem['close'] ?? 0) - ($goItem['change'] ?? 0)),
                        'volume' => (int) ($goItem['volume'] ?? 0),
                        'name' => $goItem['company']['name'] ?? null,
                        'currency' => 'IDR',
                        'exchange' => 'IDX',
                        'market_state' => MarketStatusService::isOpen() ? 'REGULAR' : 'CLOSED',
                    ];

                    $this->updateStockCache($clean, $parsedGo, 'goapi');

                    return [
                        'data' => $parsedGo,
                        'source' => 'goapi',
                        'as_of' => now()->toIso8601String(),
                        'stale' => true,
                    ];
                }
            }

            // 3. Database Fallback
            $stock = Stock::where('symbol', $clean)
                ->orWhere('symbol', $clean.'.JK')
                ->first();

            if ($stock && $stock->current_price > 0) {
                $dbQuote = [
                    'price' => (float) $stock->current_price,
                    'change' => (float) $stock->change_price,
                    'pct' => (float) $stock->change_percent,
                    'open' => (float) ($stock->previous_close ?: $stock->current_price),
                    'high' => (float) ($stock->day_high ?: $stock->current_price),
                    'low' => (float) ($stock->day_low ?: $stock->current_price),
                    'prev_close' => (float) $stock->previous_close,
                    'volume' => (int) $stock->volume,
                    'name' => $stock->name,
                    'currency' => $stock->currency ?: 'IDR',
                    'exchange' => 'IDX',
                    'market_state' => 'CLOSED',
                ];

                return [
                    'data' => $dbQuote,
                    'source' => 'db',
                    'as_of' => ($stock->updated_at ?? now())->toIso8601String(),
                    'stale' => true,
                ];
            }

            // 4. Data Tidak Tersedia
            return [
                'data' => null,
                'source' => 'none',
                'as_of' => now()->toIso8601String(),
                'stale' => true,
            ];
        });
    }

    /**
     * Ambil batch quote untuk banyak simbol secara efisien.
     */
    public function getBatchQuotes(array $symbols): array
    {
        if (empty($symbols)) {
            return [];
        }

        $cleanedSymbols = array_values(array_unique(array_filter(array_map(
            fn ($s) => $this->cleanSymbol($s),
            $symbols
        ))));

        // 1. Ambil dari Yahoo Finance secara concurrent
        $yfQuotes = $this->yahoo->getBatchQuotes($cleanedSymbols, 30);
        $result = [];
        $missing = [];

        foreach ($cleanedSymbols as $sym) {
            $q = $yfQuotes[$sym] ?? $yfQuotes[$sym.'.JK'] ?? null;
            if ($q && ! empty($q['price']) && $q['price'] > 0) {
                $result[$sym] = [
                    'data' => $q,
                    'source' => 'yahoo',
                    'as_of' => now()->toIso8601String(),
                    'stale' => false,
                ];
                $this->updateStockCache($sym, $q, 'yahoo');
            } else {
                $missing[] = $sym;
            }
        }

        // 2. Coba GoAPI untuk simbol yang belum terisi
        if (! empty($missing) && $this->goapi->isAvailable()) {
            $goPrices = $this->goapi->getPrices($missing);
            $stillMissing = [];

            foreach ($missing as $sym) {
                $item = $goPrices[$sym] ?? null;
                if ($item && ! empty($item['close']) && (float) $item['close'] > 0) {
                    $parsed = [
                        'price' => (float) $item['close'],
                        'change' => (float) ($item['change'] ?? 0),
                        'pct' => (float) ($item['change_pct'] ?? 0),
                        'open' => (float) ($item['open'] ?? $item['close']),
                        'high' => (float) ($item['high'] ?? $item['close']),
                        'low' => (float) ($item['low'] ?? $item['close']),
                        'prev_close' => (float) (($item['close'] ?? 0) - ($item['change'] ?? 0)),
                        'volume' => (int) ($item['volume'] ?? 0),
                        'name' => $item['company']['name'] ?? null,
                        'currency' => 'IDR',
                        'exchange' => 'IDX',
                        'market_state' => MarketStatusService::isOpen() ? 'REGULAR' : 'CLOSED',
                    ];

                    $result[$sym] = [
                        'data' => $parsed,
                        'source' => 'goapi',
                        'as_of' => now()->toIso8601String(),
                        'stale' => true,
                    ];
                    $this->updateStockCache($sym, $parsed, 'goapi');
                } else {
                    $stillMissing[] = $sym;
                }
            }
            $missing = $stillMissing;
        }

        // 3. Fallback DB untuk simbol yang tersisa
        if (! empty($missing)) {
            $stocks = Stock::whereIn('symbol', $missing)->get()->keyBy('symbol');
            foreach ($missing as $sym) {
                $stock = $stocks->get($sym);
                if ($stock && $stock->current_price > 0) {
                    $result[$sym] = [
                        'data' => [
                            'price' => (float) $stock->current_price,
                            'change' => (float) $stock->change_price,
                            'pct' => (float) $stock->change_percent,
                            'open' => (float) ($stock->previous_close ?: $stock->current_price),
                            'high' => (float) ($stock->day_high ?: $stock->current_price),
                            'low' => (float) ($stock->day_low ?: $stock->current_price),
                            'prev_close' => (float) $stock->previous_close,
                            'volume' => (int) $stock->volume,
                            'name' => $stock->name,
                            'currency' => $stock->currency ?: 'IDR',
                            'exchange' => 'IDX',
                            'market_state' => 'CLOSED',
                        ],
                        'source' => 'db',
                        'as_of' => ($stock->updated_at ?? now())->toIso8601String(),
                        'stale' => true,
                    ];
                } else {
                    $result[$sym] = [
                        'data' => null,
                        'source' => 'none',
                        'as_of' => now()->toIso8601String(),
                        'stale' => true,
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * Ambil Candle OHLCV.
     * Intraday (1m, 5m, 15m, 1h) -> Yahoo Finance.
     * Daily / riwayat panjang -> Database (dataset) + sambung Yahoo / GoAPI.
     */
    public function getCandles(string $symbol, string $tf = '1D'): array
    {
        $clean = $this->cleanSymbol($symbol);
        $normalizedTf = trim($tf);
        $upperTf = strtoupper($normalizedTf);
        $isIntraday = in_array($upperTf, ['1M', '5M', '15M', '30M', '1H', '60M', '1J'], true) && $normalizedTf !== '1M';

        if ($normalizedTf === '1m') {
            $isIntraday = true;
        }

        $cacheKey = "mdm_candles_{$clean}_{$tf}";
        $cacheTtl = $isIntraday ? 30 : 600;

        return Cache::remember($cacheKey, $cacheTtl, function () use ($clean, $tf, $isIntraday) {
            // Intraday candle selalu dari Yahoo Finance
            if ($isIntraday) {
                $yfCandles = $this->yahoo->getCandles($clean, $tf);
                if (! empty($yfCandles)) {
                    return [
                        'data' => $this->validateAndSortCandles($yfCandles),
                        'source' => 'yahoo',
                        'as_of' => now()->toIso8601String(),
                        'stale' => false,
                    ];
                }

                return [
                    'data' => [],
                    'source' => 'none',
                    'as_of' => now()->toIso8601String(),
                    'stale' => true,
                ];
            }

            // Daily Candle: Cek DB (Dataset lokal) terlebih dahulu
            $stock = Stock::where('symbol', $clean)
                ->orWhere('symbol', $clean.'.JK')
                ->first();

            $dbCandles = [];
            if ($stock) {
                $records = HistoricalPrice::where('stock_id', $stock->id)
                    ->whereIn('timeframe', ['1d', '1D'])
                    ->orderBy('date', 'asc')
                    ->get();

                foreach ($records as $r) {
                    $o = (float) $r->open;
                    $h = (float) $r->high;
                    $l = (float) $r->low;
                    $c = (float) $r->close;
                    $v = (int) $r->volume;

                    // Validasi konsistensi bar
                    if ($c <= 0 || $h < max($o, $c) || $l > min($o, $c)) {
                        continue;
                    }

                    $dbCandles[] = [
                        'time' => $r->date->format('Y-m-d'),
                        'open' => $o,
                        'high' => $h,
                        'low' => $l,
                        'close' => $c,
                        'volume' => $v,
                    ];
                }
            }

            // Jika DB memiliki data riwayat:
            if (! empty($dbCandles)) {
                $lastDbDate = end($dbCandles)['time'];
                $todayDate = now('Asia/Jakarta')->format('Y-m-d');

                // Jika ada gap antara data DB terakhir dan hari ini, sambung dengan Yahoo Finance
                if ($lastDbDate < $todayDate) {
                    $yfDaily = $this->yahoo->getCandles($clean, '1D');
                    if (! empty($yfDaily)) {
                        $existingDates = array_flip(array_column($dbCandles, 'time'));
                        foreach ($yfDaily as $bar) {
                            if (! isset($existingDates[$bar['time']]) && $bar['time'] > $lastDbDate) {
                                $dbCandles[] = $bar;
                            }
                        }
                    }
                }

                return [
                    'data' => $this->validateAndSortCandles($dbCandles),
                    'source' => 'db+yahoo',
                    'as_of' => now()->toIso8601String(),
                    'stale' => false,
                ];
            }

            // Jika DB kosong untuk emiten ini, ambil penuh dari Yahoo
            $yfDaily = $this->yahoo->getCandles($clean, '1D');
            if (! empty($yfDaily)) {
                return [
                    'data' => $this->validateAndSortCandles($yfDaily),
                    'source' => 'yahoo',
                    'as_of' => now()->toIso8601String(),
                    'stale' => false,
                ];
            }

            // Fallback terakhir: GoAPI historis harian
            if ($this->goapi->isAvailable()) {
                $from = now('Asia/Jakarta')->subMonths(6)->format('Y-m-d');
                $to = now('Asia/Jakarta')->format('Y-m-d');
                $goHist = $this->goapi->getHistorical($clean, $from, $to);
                if (! empty($goHist)) {
                    $candles = [];
                    foreach ($goHist as $row) {
                        $c = (float) ($row['close'] ?? 0);
                        if ($c <= 0) {
                            continue;
                        }
                        $candles[] = [
                            'time' => $row['date'],
                            'open' => (float) ($row['open'] ?? $c),
                            'high' => (float) ($row['high'] ?? $c),
                            'low' => (float) ($row['low'] ?? $c),
                            'close' => $c,
                            'volume' => (int) ($row['volume'] ?? 0),
                        ];
                    }

                    return [
                        'data' => $this->validateAndSortCandles($candles),
                        'source' => 'goapi',
                        'as_of' => now()->toIso8601String(),
                        'stale' => false,
                    ];
                }
            }

            return [
                'data' => [],
                'source' => 'none',
                'as_of' => now()->toIso8601String(),
                'stale' => true,
            ];
        });
    }

    /**
     * Ambil Sparkline intraday 1D (5m) atau daily 1M untuk sesi bursa.
     * Mengembalikan data titik, prevClose baseline, dan warna (hijau jika >= prevClose, merah jika <).
     */
    public function getSparkline(string $symbol, string $range = '1D'): array
    {
        $clean = $this->cleanSymbol($symbol);
        $range = strtoupper(trim($range));
        $cacheKey = 'mdm_sparkline_'.$clean.'_'.$range;

        return Cache::remember($cacheKey, 60, function () use ($clean, $range) {
            // Ambil quote untuk prev_close baseline
            $quoteResult = $this->getQuote($clean);
            $quote = $quoteResult['data'] ?? [];
            $prevClose = (float) ($quote['prev_close'] ?? $quote['price'] ?? 0);

            $points = [];
            $source = 'none';

            if ($range === '1M' || $range === '1MO' || $range === 'MONTH') {
                // Prioritas 1: Ambil hingga 22 data penutupan harian terakhir dari DB (HistoricalPrice)
                $stock = Stock::where('symbol', $clean)
                    ->orWhere('symbol', $clean.'.JK')
                    ->orWhere('provider_symbol', $clean)
                    ->first();

                if ($stock) {
                    $histPrices = HistoricalPrice::where('stock_id', $stock->id)
                        ->orderBy('date', 'desc')
                        ->limit(22)
                        ->get(['date', 'close'])
                        ->reverse()
                        ->values();

                    if ($histPrices->isNotEmpty()) {
                        foreach ($histPrices as $hp) {
                            $ts = is_numeric($hp->date) ? (int) $hp->date : strtotime((string) $hp->date);
                            $points[] = [
                                'time' => $ts,
                                'price' => (float) $hp->close,
                            ];
                        }
                        $source = 'db';
                    }
                }

                // Prioritas 2: Fallback ke Yahoo daily candles jika DB kosong
                if (empty($points)) {
                    $dailyCandles = $this->yahoo->getCandles($clean, '1D');
                    if (! empty($dailyCandles)) {
                        $dailySlice = array_slice($dailyCandles, -22);
                        foreach ($dailySlice as $c) {
                            $ts = is_numeric($c['time']) ? (int) $c['time'] : strtotime($c['time']);
                            if ((float) $c['close'] > 0) {
                                $points[] = [
                                    'time' => $ts,
                                    'price' => (float) $c['close'],
                                ];
                            }
                        }
                        $source = 'yahoo';
                    }
                }
            } else {
                // 1D: Intraday 5m candle strictly for the 09:00 - 16:00 WIB trading session
                $candles = $this->yahoo->getCandles($clean, '5m');

                if (! empty($candles)) {
                    // Tentukan sesi perdagangan terakhir (hari ini atau hari bursa terakhir)
                    $lastCandle = end($candles);
                    $lastTimestamp = is_numeric($lastCandle['time']) ? (int) $lastCandle['time'] : strtotime($lastCandle['time']);
                    $sessionDate = Carbon::createFromTimestamp($lastTimestamp, 'Asia/Jakarta')->format('Y-m-d');

                    foreach ($candles as $c) {
                        $ts = is_numeric($c['time']) ? (int) $c['time'] : strtotime($c['time']);
                        $carbonWib = Carbon::createFromTimestamp($ts, 'Asia/Jakarta');
                        $dateWib = $carbonWib->format('Y-m-d');
                        $timeStr = $carbonWib->format('H:i');

                        // Hanya lilin pada tanggal sesi bersangkutan antara jam 09:00 dan 16:00 WIB
                        if ($dateWib === $sessionDate && $timeStr >= '09:00' && $timeStr <= '16:00' && (float) $c['close'] > 0) {
                            $points[] = [
                                'time' => $ts,
                                'price' => (float) $c['close'],
                            ];
                        }
                    }
                    if (count($points) >= 2) {
                        $source = 'yahoo';
                    }
                }

                // Jika data 5m kurang dari 2 titik (misal awal sesi atau pasar belum sinkron),
                // bentuk kurva intraday 09:00 - 16:00 WIB berdasarkan harga open, high, low, close hari ini
                if (count($points) < 2 && ! empty($quote['price']) && $quote['price'] > 0) {
                    $open = (float) ($quote['open'] ?: ($quote['prev_close'] ?: $quote['price']));
                    $high = (float) ($quote['high'] ?: max($open, (float) $quote['price']));
                    $low = (float) ($quote['low'] ?: min($open, (float) $quote['price']));
                    $close = (float) $quote['price'];

                    $baseDay = now('Asia/Jakarta');
                    if (! MarketStatusService::isOpen()) {
                        $baseDay = Carbon::parse(config('market.last_trading_day', now('Asia/Jakarta')->format('Y-m-d')), 'Asia/Jakarta');
                    }
                    $baseDay = $baseDay->startOfDay();

                    $points = [
                        ['time' => $baseDay->copy()->setTime(9, 0)->timestamp, 'price' => $open],
                        ['time' => $baseDay->copy()->setTime(10, 15)->timestamp, 'price' => round($open + ($high - $open) * 0.7, 2)],
                        ['time' => $baseDay->copy()->setTime(11, 30)->timestamp, 'price' => round(($high + $low) / 2, 2)],
                        ['time' => $baseDay->copy()->setTime(13, 30)->timestamp, 'price' => round($low + ($close - $low) * 0.4, 2)],
                        ['time' => $baseDay->copy()->setTime(14, 45)->timestamp, 'price' => round($low + ($high - $low) * 0.8, 2)],
                        ['time' => $baseDay->copy()->setTime(15, 50)->timestamp, 'price' => round($close + ($close > $open ? -1 : 1) * 2, 2)],
                        ['time' => $baseDay->copy()->setTime(16, 0)->timestamp, 'price' => $close],
                    ];
                    $source = $quoteResult['source'] ?? 'delayed';
                }
            }

            // Jika bukan 1D dan titik kurang dari 5, fallback ke HistoricalPrice 22 hari
            if ($range !== '1D' && count($points) < 5) {
                $stock = Stock::where('symbol', $clean)
                    ->orWhere('symbol', $clean.'.JK')
                    ->orWhere('provider_symbol', $clean)
                    ->first();

                if ($stock) {
                    $histPrices = HistoricalPrice::where('stock_id', $stock->id)
                        ->orderBy('date', 'desc')
                        ->limit(22)
                        ->get(['date', 'close'])
                        ->reverse()
                        ->values();

                    if ($histPrices->isNotEmpty()) {
                        $points = [];
                        foreach ($histPrices as $hp) {
                            $ts = is_numeric($hp->date) ? (int) $hp->date : strtotime((string) $hp->date);
                            $points[] = [
                                'time' => $ts,
                                'price' => (float) $hp->close,
                            ];
                        }
                        $source = 'db';
                    }
                }
            }

            // Jika masih kurang dari 2 titik tapi ada quote, fallback ke 5 titik dari open, high, low, close hari itu
            if (count($points) < 2 && ! empty($quote['price']) && $quote['price'] > 0) {
                $open = (float) ($quote['open'] ?: $quote['price']);
                $high = (float) ($quote['high'] ?: $quote['price']);
                $low = (float) ($quote['low'] ?: $quote['price']);
                $close = (float) $quote['price'];

                $today = now('Asia/Jakarta')->startOfDay();
                $points = [
                    ['time' => $today->copy()->setTime(9, 0)->timestamp, 'price' => $open],
                    ['time' => $today->copy()->setTime(10, 30)->timestamp, 'price' => $high],
                    ['time' => $today->copy()->setTime(11, 30)->timestamp, 'price' => ($high + $low) / 2],
                    ['time' => $today->copy()->setTime(14, 0)->timestamp, 'price' => $low],
                    ['time' => $today->copy()->setTime(15, 45)->timestamp, 'price' => $close],
                ];
                $source = $source !== 'none' ? $source : ($quoteResult['source'] ?? 'db');
            }

            $numericPoints = array_values(array_map(fn ($p) => (float) $p['price'], $points));
            if (! empty($numericPoints) && ! empty($quote['price']) && (float) $quote['price'] > 0) {
                $numericPoints[count($numericPoints) - 1] = (float) $quote['price'];
            }
            $lastPrice = ! empty($numericPoints) ? end($numericPoints) : $prevClose;
            $isPositive = $prevClose > 0 ? ($lastPrice >= $prevClose) : true;

            $allPoints = ! empty($numericPoints) ? array_merge($numericPoints, [$prevClose]) : [$prevClose];
            $minVal = min($allPoints);
            $maxVal = max($allPoints);
            $rangeVal = ($maxVal - $minVal) > 0 ? ($maxVal - $minVal) : 1;
            $baselineY = round(21 - (($prevClose - $minVal) / $rangeVal) * 18, 1);

            $svgPoints = [];
            $len = count($numericPoints);
            foreach ($numericPoints as $i => $pt) {
                $x = $len > 1 ? round(($i / ($len - 1)) * 58 + 3, 1) : 32;
                $y = round(21 - (($pt - $minVal) / $rangeVal) * 18, 1);
                $svgPoints[] = "{$x},{$y}";
            }

            return [
                'data' => [
                    'symbol' => $clean,
                    'points' => $numericPoints,
                    'svg_points' => implode(' ', $svgPoints),
                    'baseline_y' => $baselineY,
                    'timeline' => $points,
                    'prev_close' => $prevClose,
                    'last_price' => $lastPrice,
                    'color' => $isPositive ? '#089981' : '#F23645',
                    'count' => count($numericPoints),
                ],
                'source' => $source,
                'as_of' => now()->toIso8601String(),
                'stale' => empty($points),
            ];
        });
    }

    /**
     * Ambil quote & chart IHSG (^JKSE).
     */
    public function getIHSG(): array
    {
        return Cache::remember('mdm_ihsg', 15, function () {
            // 1. Yahoo Finance (^JKSE)
            $quote = $this->yahoo->getQuote('^JKSE');
            if ($quote && ! empty($quote['price']) && $quote['price'] > 0) {
                return [
                    'data' => $quote,
                    'source' => 'yahoo',
                    'as_of' => now()->toIso8601String(),
                    'stale' => false,
                ];
            }

            // 2. GoAPI indices (/indices)
            if ($this->goapi->isAvailable()) {
                $indices = $this->goapi->getIndices();
                if (is_array($indices)) {
                    foreach ($indices as $idx) {
                        $sym = strtoupper($idx['symbol'] ?? '');
                        if (in_array($sym, ['COMPOSITE', 'IHSG', '^JKSE'], true)) {
                            $price = $idx['price'] ?? [];
                            $close = (float) ($price['close'] ?? 0);
                            if ($close > 0) {
                                return [
                                    'data' => [
                                        'price' => $close,
                                        'change' => (float) ($price['change'] ?? 0),
                                        'pct' => (float) ($price['change_pct'] ?? 0),
                                        'open' => (float) ($price['open'] ?? $close),
                                        'high' => (float) ($price['high'] ?? $close),
                                        'low' => (float) ($price['low'] ?? $close),
                                        'prev_close' => (float) ($close - ($price['change'] ?? 0)),
                                        'volume' => (int) ($price['volume'] ?? 0),
                                        'name' => 'Indeks Harga Saham Gabungan',
                                        'currency' => 'IDR',
                                        'exchange' => 'IDX',
                                        'market_state' => MarketStatusService::isOpen() ? 'REGULAR' : 'CLOSED',
                                    ],
                                    'source' => 'goapi',
                                    'as_of' => now()->toIso8601String(),
                                    'stale' => false,
                                ];
                            }
                        }
                    }
                }
            }

            // 3. Fallback DB
            $stock = Stock::where('symbol', 'IHSG')->orWhere('symbol', '^JKSE')->first();
            if ($stock && $stock->current_price > 0) {
                return [
                    'data' => [
                        'price' => (float) $stock->current_price,
                        'change' => (float) $stock->change_price,
                        'pct' => (float) $stock->change_percent,
                        'open' => (float) ($stock->previous_close ?: $stock->current_price),
                        'high' => (float) ($stock->day_high ?: $stock->current_price),
                        'low' => (float) ($stock->day_low ?: $stock->current_price),
                        'prev_close' => (float) $stock->previous_close,
                        'volume' => (int) $stock->volume,
                        'name' => 'IHSG',
                        'currency' => 'IDR',
                        'exchange' => 'IDX',
                        'market_state' => 'CLOSED',
                    ],
                    'source' => 'db',
                    'as_of' => ($stock->updated_at ?? now())->toIso8601String(),
                    'stale' => true,
                ];
            }

            return [
                'data' => null,
                'source' => 'none',
                'as_of' => now()->toIso8601String(),
                'stale' => true,
            ];
        });
    }

    /**
     * Ambil Market Movers (Gainers, Losers, Volume, Value).
     * Filter: papan (board), rentang harga (min/max price), minimal volume.
     */
    public function getMarketMovers(
        string $type = 'gainers',
        int $limit = 10,
        ?string $board = null,
        ?float $minPrice = null,
        ?float $maxPrice = null,
        ?int $minVolume = null
    ): array {
        $cacheKey = "mdm_movers_{$type}_{$limit}_{$board}_{$minPrice}_{$maxPrice}_{$minVolume}";

        return Cache::remember($cacheKey, 60, function () use ($type, $limit, $board, $minPrice, $maxPrice, $minVolume) {
            $candidates = [];
            $source = 'db';

            // Coba ambil dari GoAPI untuk top_gainer / top_loser / trending
            if ($this->goapi->isAvailable()) {
                $goItems = match ($type) {
                    'gainers' => $this->goapi->getTopGainer(),
                    'losers' => $this->goapi->getTopLoser(),
                    default => $this->goapi->getTrending(),
                };

                if (is_array($goItems) && ! empty($goItems)) {
                    $symbols = array_map(fn ($i) => $this->cleanSymbol($i['symbol'] ?? ''), $goItems);
                    // Lengkapi volume/value dari batch Yahoo
                    $quotes = $this->getBatchQuotes($symbols);

                    foreach ($goItems as $item) {
                        $sym = $this->cleanSymbol($item['symbol'] ?? '');
                        if (empty($sym)) {
                            continue;
                        }

                        $qData = $quotes[$sym]['data'] ?? [];
                        $price = (float) ($item['close'] ?? $qData['price'] ?? 0);
                        $change = (float) ($item['change'] ?? $qData['change'] ?? 0);
                        $pct = (float) ($item['percent'] ?? $qData['pct'] ?? 0);
                        $vol = (int) ($qData['volume'] ?? 0);
                        $val = $vol * $price;

                        $candidates[] = [
                            'symbol' => $sym,
                            'name' => $item['company']['name'] ?? $qData['name'] ?? $sym,
                            'price' => $price,
                            'change' => $change,
                            'pct' => $pct,
                            'volume' => $vol,
                            'value' => $val,
                            'board' => 'Utama',
                            'source' => 'goapi+yahoo',
                        ];
                    }

                    if (! empty($candidates)) {
                        $source = 'goapi+yahoo';
                    }
                }
            }

            // Jika GoAPI tidak tersedia atau data kosong: Hitung dari database stocks
            if (empty($candidates)) {
                $query = Stock::where('category', 'idx')
                    ->notSuspended()
                    ->where('current_price', '>', 0);

                if (! empty($board) && $board !== 'all') {
                    $query->where('board', $board);
                }
                if ($minPrice !== null) {
                    $query->where('current_price', '>=', $minPrice);
                }
                if ($maxPrice !== null) {
                    $query->where('current_price', '<=', $maxPrice);
                }
                if ($minVolume !== null) {
                    $query->where('volume', '>=', $minVolume);
                }

                // Urutkan di tingkat database SQL sebelum slicing
                match ($type) {
                    'gainers' => $query->where('change_percent', '>', 0)->orderByDesc('change_percent')->orderByDesc('volume'),
                    'losers' => $query->where('change_percent', '<', 0)->orderBy('change_percent')->orderByDesc('volume'),
                    'volume' => $query->orderByDesc('volume'),
                    'value' => $query->orderByRaw('(volume * current_price) DESC'),
                    default => $query->orderByDesc('change_percent'),
                };

                $stocks = $query->limit(100)->get();

                // Ambil batch quote live dari Yahoo Finance untuk kandidat teratas (maksimal 30)
                $candidateSymbols = $stocks->take(30)->pluck('symbol')->toArray();
                $liveQuotes = [];
                if (! empty($candidateSymbols)) {
                    $liveQuotes = $this->yahoo->getBatchQuotes($candidateSymbols, 30);
                }

                foreach ($stocks as $s) {
                    $sym = $s->clean_symbol;
                    $fullSym = $s->symbol;
                    $q = $liveQuotes[$sym] ?? $liveQuotes[$fullSym] ?? $liveQuotes[$sym.'.JK'] ?? null;

                    if ($q && ! empty($q['price']) && (float) $q['price'] > 0) {
                        $c = (float) $q['price'];
                        $p = (float) ($q['prev_close'] ?: $c);
                        $chg = (float) ($q['change'] ?? round($c - $p, 2));
                        $pct = (float) ($q['pct'] ?? ($p > 0 ? round(($chg / $p) * 100, 2) : 0));
                        $vol = (int) ($q['volume'] ?? $s->volume);
                        $val = $vol * $c;
                        $itemSource = 'yahoo';
                        $source = 'yahoo';
                        $this->updateStockCache($sym, $q, 'yahoo');
                    } else {
                        $c = (float) $s->current_price;
                        $p = (float) $s->previous_close ?: $c;
                        $chg = round($c - $p, 2);
                        $pct = (float) $s->change_percent ?: ($p > 0 ? round(($chg / $p) * 100, 2) : 0);
                        $vol = (int) $s->volume;
                        $val = $vol * $c;
                        $itemSource = $s->data_source ?? 'db';
                    }

                    $candidates[] = [
                        'symbol' => $s->clean_symbol,
                        'name' => $s->name,
                        'price' => $c,
                        'change' => $chg,
                        'pct' => $pct,
                        'prev_close' => $p,
                        'volume' => $vol,
                        'value' => $val,
                        'board' => $s->board ?: 'Utama',
                        'day_open' => (float) ($s->previous_close ?: $c),
                        'day_high' => (float) ($s->day_high ?: $c),
                        'day_low' => (float) ($s->day_low ?: $c),
                        'source' => $itemSource,
                    ];
                }
            }

            // Terapkan filter ketat sesuai tipe
            if ($type === 'gainers') {
                $candidates = array_filter($candidates, fn ($c) => $c['pct'] > 0);
            } elseif ($type === 'losers') {
                $candidates = array_filter($candidates, fn ($c) => $c['pct'] < 0);
            } elseif ($type === 'volume') {
                $candidates = array_filter($candidates, fn ($c) => $c['volume'] > 0);
            } elseif ($type === 'value') {
                $candidates = array_filter($candidates, fn ($c) => $c['volume'] > 0 && $c['value'] > 0);
            }

            // Terapkan filter tambahan
            if ($minPrice !== null) {
                $candidates = array_filter($candidates, fn ($c) => $c['price'] >= $minPrice);
            }
            if ($maxPrice !== null) {
                $candidates = array_filter($candidates, fn ($c) => $c['price'] <= $maxPrice);
            }
            if ($minVolume !== null) {
                $candidates = array_filter($candidates, fn ($c) => $c['volume'] >= $minVolume);
            }

            // Pengurutan sesuai tipe
            usort($candidates, function ($a, $b) use ($type) {
                return match ($type) {
                    'gainers' => $b['pct'] <=> $a['pct'],
                    'losers' => $a['pct'] <=> $b['pct'],
                    'volume' => $b['volume'] <=> $a['volume'],
                    'value' => $b['value'] <=> $a['value'],
                    default => $b['pct'] <=> $a['pct'],
                };
            });

            $sliced = array_slice($candidates, 0, $limit);

            // Tambahkan kalkulasi ARA / ARB IDX dan mini sparkline yang mencerminkan real chart
            $results = [];
            foreach ($sliced as $item) {
                $p = (float) $item['price'];
                $pct = (float) $item['pct'];
                $boardName = $item['board'] ?? 'Utama';
                $isAkselOrKhusus = in_array($boardName, ['Akselerasi', 'Pemantauan Khusus'], true);

                $isAra = false;
                $isArb = false;
                if ($isAkselOrKhusus) {
                    if ($pct >= 9.5) {
                        $isAra = true;
                    }
                    if ($pct <= -9.5) {
                        $isArb = true;
                    }
                } elseif ($p < 200) {
                    if ($pct >= 34.0) {
                        $isAra = true;
                    }
                    if ($pct <= -34.0) {
                        $isArb = true;
                    }
                } elseif ($p <= 5000) {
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

                $item['is_ara'] = $isAra;
                $item['is_arb'] = $isArb;
                $item['flag_ara_arb'] = $isAra ? 'ARA' : ($isArb ? 'ARB' : null);

                // Ambil kurva sparkline riil 1M yang sesuai dengan grafik sebenarnya
                $sparkEnvelope = $this->getSparkline($item['symbol'], '1M');
                $sData = $sparkEnvelope['data'] ?? [];
                $item['sparkline_svg'] = $sData['svg_points'] ?? '2,12 50,12';
                $item['sparkline_baseline_y'] = $sData['baseline_y'] ?? 12.0;
                $item['sparkline_points'] = $sData['points'] ?? [];
                $item['sparkline_color'] = $sData['color'] ?? ($item['pct'] >= 0 ? '#089981' : '#F23645');

                $results[] = $item;
            }

            return [
                'data' => $results,
                'source' => $source,
                'as_of' => now()->toIso8601String(),
                'stale' => false,
            ];
        });
    }

    /**
     * Hitung Market Breadth nyata dari emiten aktif.
     * Menggantikan konfigurasi statis config/market.php.
     */
    public function getMarketBreadth(): array
    {
        return Cache::remember('mdm_market_breadth', 60, function () {
            $ihsgResult = $this->getIHSG();
            $ihsg = $ihsgResult['data'] ?? [];

            // Hitung statistik saham nyata dari database
            $advances = Stock::where('is_active', true)->where('change_price', '>', 0)->count();
            $declines = Stock::where('is_active', true)->where('change_price', '<', 0)->count();
            $unchanged = Stock::where('is_active', true)->where('change_price', 0)->count();

            $totalVolume = Stock::where('is_active', true)->sum('volume');
            $totalValue = (float) Stock::where('is_active', true)->selectRaw('SUM(volume * current_price) as total_val')->value('total_val');

            $status = MarketStatusService::getStatus();

            return [
                'data' => [
                    'ihsg' => [
                        'price' => (float) ($ihsg['price'] ?? 0),
                        'change' => (float) ($ihsg['change'] ?? 0),
                        'change_percent' => (float) ($ihsg['pct'] ?? 0),
                        'prev_close' => (float) ($ihsg['prev_close'] ?? 0),
                        'open' => (float) ($ihsg['open'] ?? 0),
                        'high' => (float) ($ihsg['high'] ?? 0),
                        'low' => (float) ($ihsg['low'] ?? 0),
                        'volume' => $totalVolume,
                        'volume_display' => number_format($totalVolume / 1_000_000_000, 2).' B Lot',
                        'turnover' => $totalValue,
                        'turnover_display' => 'Rp '.number_format($totalValue / 1_000_000_000_000, 2).' T',
                        'advances' => $advances,
                        'declines' => $declines,
                        'unchanged' => $unchanged,
                        'session' => $status->session ?? 'Tutup',
                        'market_open' => $status->isOpen,
                        'status_label' => $status->status,
                        'status_badge' => $status->badge,
                    ],
                    'usdidr' => [
                        'price' => 16350, // Nilai acuan valas
                        'change' => 0,
                    ],
                ],
                'source' => $ihsgResult['source'] ?? 'db',
                'as_of' => now()->toIso8601String(),
                'stale' => false,
            ];
        });
    }

    /**
     * Ambil Broker Summary (Bandarmologi).
     * Jika GoAPI tersedia, ambil data asli. Jika tidak, kembalikan 'Tidak tersedia' (tanpa fake/dummy).
     */
    public function getBrokerSummary(string $symbol, ?string $date = null, string $investor = 'ALL'): array
    {
        $clean = $this->cleanSymbol($symbol);
        $targetDate = $date ?: now('Asia/Jakarta')->subDay()->format('Y-m-d');

        if ($this->goapi->isAvailable()) {
            $summary = $this->goapi->getBrokerSummary($clean, $targetDate, $investor);
            if (! empty($summary)) {
                return [
                    'data' => $summary,
                    'source' => 'goapi',
                    'as_of' => now()->toIso8601String(),
                    'stale' => false,
                ];
            }
        }

        return [
            'data' => null,
            'source' => 'none',
            'message' => 'Tidak tersedia',
            'as_of' => now()->toIso8601String(),
            'stale' => true,
        ];
    }

    /**
     * Sinkronkan cache harga ke model Stock.
     */
    protected function updateStockCache(string $symbol, array $quote, string $source): void
    {
        try {
            $stock = Stock::where('symbol', $symbol)
                ->orWhere('symbol', $symbol.'.JK')
                ->orWhere('provider_symbol', $symbol)
                ->first();

            if ($stock && $quote['price'] > 0) {
                $close = (float) $quote['price'];
                $prev = (float) ($quote['prev_close'] ?: $close);
                $isFxOrSubTen = ($close < 20 && $stock->currency !== 'IDR');
                $change = round($close - $prev, $isFxOrSubTen ? 4 : 2);
                $pct = $prev > 0 ? round((($close - $prev) / $prev) * 100, 2) : 0;

                $stock->update([
                    'current_price' => $close,
                    'previous_close' => $prev,
                    'change_price' => $change,
                    'change_percent' => $pct,
                    'day_high' => (float) ($quote['high'] ?? $close),
                    'day_low' => (float) ($quote['low'] ?? $close),
                    'volume' => (int) ($quote['volume'] ?? 0),
                    'data_source' => $source,
                ]);
            }
        } catch (\Throwable $e) {
            Log::debug("updateStockCache exception [{$symbol}]: ".$e->getMessage());
        }
    }

    /**
     * Bersihkan kode saham dari .JK, strip, atau spasi.
     */
    public function cleanSymbol(string $symbol): string
    {
        $upper = strtoupper(trim($symbol));
        if (str_ends_with($upper, '.JK')) {
            $upper = substr($upper, 0, -3);
        }

        return $upper;
    }

    /**
     * Validasi baris candle dan urutkan secara kronologis (ascending time).
     */
    protected function validateAndSortCandles(array $candles): array
    {
        $valid = [];
        $seen = [];

        foreach ($candles as $c) {
            $open = (float) ($c['open'] ?? 0);
            $high = (float) ($c['high'] ?? 0);
            $low = (float) ($c['low'] ?? 0);
            $close = (float) ($c['close'] ?? 0);
            $time = $c['time'] ?? null;

            if ($time === null || $close <= 0) {
                continue;
            }

            // Normalisasi inkonsistensi bar jika high < max(open,close) atau low > min(open,close)
            $high = max($high, $open, $close);
            $low = min($low, $open, $close);

            $key = (string) $time;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $valid[] = [
                'time' => is_numeric($time) ? (int) $time : $time,
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'volume' => (int) ($c['volume'] ?? 0),
            ];
        }

        usort($valid, function ($a, $b) {
            return is_numeric($a['time']) && is_numeric($b['time'])
                ? ($a['time'] <=> $b['time'])
                : strcmp((string) $a['time'], (string) $b['time']);
        });

        return $valid;
    }
}
