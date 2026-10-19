<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * YahooFinanceService
 *
 * Ambil data harga saham BEI dari Yahoo Finance (tidak resmi, gratis).
 * Simbol BEI memakai suffix .JK: BBCA.JK, BMRI.JK, ^JKSE (IHSG).
 *
 * Keterbatasan:
 *  - Delay ~15 menit dari bursa
 *  - Tidak ada SLA resmi — bisa berubah/mati kapan saja
 *  - Jika gagal, otomatis fallback ke data DB (simulated/estimate)
 *
 * Cache: quote 5 menit, candle 15 menit.
 */
class YahooFinanceService
{
    private const BASE = 'https://query1.finance.yahoo.com';

    private function shouldSkipLiveHttp(): bool
    {
        if (! app()->environment('testing')) {
            return false;
        }

        try {
            $root = Http::getFacadeRoot();
            $ref = new \ReflectionProperty($root, 'stubCallbacks');
            $ref->setAccessible(true);
            $callbacks = $ref->getValue($root);

            return $callbacks->isEmpty();
        } catch (\Throwable) {
            return true;
        }
    }

    /** Ambil satu quote. Return array atau null jika gagal. */
    public function getQuote(string $symbol, int $ttl = 60): ?array
    {
        if ($this->shouldSkipLiveHttp()) {
            return null;
        }

        $yfSymbol = $this->toYfSymbol($symbol);
        $cacheKey = 'yf_quote_'.md5($yfSymbol);

        return Cache::remember($cacheKey, $ttl, function () use ($yfSymbol, $symbol) {
            try {
                $resp = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; SahamVision/1.0)',
                    'Accept' => 'application/json',
                ])->timeout(3)->get(self::BASE.'/v8/finance/chart/'.$yfSymbol, [
                    'interval' => '1d',
                    'range' => '1d',
                ]);

                if (! $resp->successful()) {
                    return null;
                }

                $data = $resp->json();

                return $this->parseChart($data);

            } catch (\Throwable $e) {
                Log::warning("YahooFinance getQuote [{$symbol}]: ".$e->getMessage());

                return null;
            }
        });
    }

    /**
     * Ambil banyak quote sekaligus via endpoint chart v8 secara concurrent (Http::pool).
     * Endpoint v7 /v7/finance/quote memerlukan otentikasi (401), sehingga chart v8
     * dipanggil paralel per chunk 15 request agar andal dan responsif.
     * Return: ['BBCA.JK' => [...quote...], 'BBCA' => [...quote...], ...]
     */
    public function getBatchQuotes(array $symbols, int $ttl = 60): array
    {
        if (empty($symbols)) {
            return [];
        }

        if ($this->shouldSkipLiveHttp()) {
            return [];
        }

        $results = [];
        $symbolsToFetch = [];

        // Cek cache per-simbol terlebih dahulu untuk performa maksimal
        foreach ($symbols as $origSymbol) {
            $yfSymbol = $this->toYfSymbol($origSymbol);
            $cacheKey = 'yf_quote_'.md5($yfSymbol);
            $cached = Cache::get($cacheKey);
            if ($cached && is_array($cached) && ! empty($cached['price'])) {
                $results[$origSymbol] = $cached;
            } else {
                $symbolsToFetch[$origSymbol] = $yfSymbol;
            }
        }

        if (empty($symbolsToFetch)) {
            return $results;
        }

        // Chunk 15 simbol per concurrent batch
        $chunks = array_chunk($symbolsToFetch, 15, true);

        foreach ($chunks as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk) {
                    $requests = [];
                    foreach ($chunk as $orig => $yf) {
                        $requests[$orig] = $pool->as($orig)
                            ->withHeaders([
                                'User-Agent' => 'Mozilla/5.0 (compatible; SahamVision/1.0)',
                                'Accept' => 'application/json',
                            ])
                            ->timeout(4)
                            ->get(self::BASE.'/v8/finance/chart/'.$yf, [
                                'interval' => '1d',
                                'range' => '1d',
                            ]);
                    }

                    return $requests;
                });

                foreach ($chunk as $orig => $yf) {
                    $resp = $responses[$orig] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $data = $resp->json();
                        $parsed = $this->parseChart($data);
                        if ($parsed && $parsed['price'] > 0) {
                            $cacheKey = 'yf_quote_'.md5($yf);
                            Cache::put($cacheKey, $parsed, $ttl);
                            $results[$orig] = $parsed;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('YahooFinance getBatchQuotes pool error: '.$e->getMessage());
            }

            if (count($chunks) > 1) {
                usleep(100_000); // 100ms jeda antar chunk
            }
        }

        return $results;
    }

    /**
     * Ambil candle OHLCV.
     * $tf: '1m', '5m', '15m', '60m', '1j', '1H', '1D', '1W', '1M', '1B', '1T'
     * Return array candle [['time','open','high','low','close','volume'], ...]
     */
    public function getCandles(string $symbol, string $tf = '1D'): array
    {
        if ($this->shouldSkipLiveHttp()) {
            return [];
        }

        $yfSymbol = $this->toYfSymbol($symbol);
        [$interval, $range, $isDailyOrLonger] = $this->tfToIntervalRange($tf);
        $cacheKey = 'yf_candle_'.md5($yfSymbol.$tf);
        $cacheTime = ! $isDailyOrLonger ? 120 : (($interval === '1d') ? 900 : 3600);

        return Cache::remember($cacheKey, $cacheTime, function () use ($yfSymbol, $interval, $range, $isDailyOrLonger, $symbol) {
            try {
                $resp = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; SahamVision/1.0)',
                    'Accept' => 'application/json',
                ])->timeout(4)->get(self::BASE.'/v8/finance/chart/'.$yfSymbol, [
                    'interval' => $interval,
                    'range' => $range,
                ]);

                if (! $resp->successful()) {
                    return [];
                }

                $data = $resp->json();

                return $this->parseCandles($data, $isDailyOrLonger);

            } catch (\Throwable $e) {
                Log::warning("YahooFinance getCandles [{$symbol}]: ".$e->getMessage());

                return [];
            }
        });
    }

    // ─────────────────────────────────────────────────────────────
    // Konversi simbol internal → Yahoo Finance
    // BBCA.JK → BBCA.JK  (sudah benar)
    // IHSG    → ^JKSE
    // ─────────────────────────────────────────────────────────────
    public function toYfSymbol(string $symbol): string
    {
        $upper = strtoupper(trim($symbol));

        if ($upper === 'IHSG' || $upper === '^JKSE') {
            return '%5EJKSE'; // URL-encoded ^JKSE
        }

        // Komoditas & Logam Mulia
        if (in_array($upper, ['XAU-USD', 'XAUUSD', 'GOLD', 'GC=F', 'XAU/USD'], true)) {
            return 'GC=F';
        }
        if (in_array($upper, ['XAG-USD', 'XAGUSD', 'SILVER', 'SI=F', 'XAG/USD'], true)) {
            return 'SI=F';
        }

        // Crypto atau format khusus (e.g. BTC-USD, ETH-USD, ^JKSE, GC=F)
        if (str_contains($upper, '-') || str_contains($upper, '=') || str_contains($upper, '^')) {
            return $upper;
        }

        // Sudah ada .JK — pakai langsung
        if (str_ends_with($upper, '.JK')) {
            return $upper;
        }

        // Pasangan forex bergaris miring (e.g. EUR/USD -> EURUSD=X)
        if (str_contains($upper, '/')) {
            return str_replace('/', '', $upper).'=X';
        }

        // Saham US umum
        $usStocks = ['NVDA', 'AAPL', 'TSLA', 'MSFT', 'AMZN', 'GOOGL', 'META', 'AMD', 'PLTR', 'COIN'];
        if (in_array($upper, $usStocks, true)) {
            return $upper;
        }

        // Simbol mengandung titik bursa lain
        if (str_contains($upper, '.')) {
            return $upper;
        }

        // Pasangan mata uang 6 huruf (e.g. EURUSD, GBPUSD, USDJPY, AUDUSD -> EURUSD=X)
        if (strlen($upper) === 6 && ctype_alpha($upper)) {
            return $upper.'=X';
        }

        // Default saham IDX: tambah suffix .JK
        return $upper.'.JK';
    }

    // ─────────────────────────────────────────────────────────────
    // Parse respons chart Yahoo Finance v8 → quote
    // ─────────────────────────────────────────────────────────────
    private function parseChart(array $data): ?array
    {
        $result = $data['chart']['result'][0] ?? null;
        if (! $result) {
            return null;
        }

        $meta = $result['meta'] ?? [];

        $close = (float) ($meta['regularMarketPrice'] ?? $meta['previousClose'] ?? 0);
        $prevClose = (float) ($meta['chartPreviousClose'] ?? $meta['previousClose'] ?? $close);

        $indicators = $result['indicators']['quote'][0] ?? [];
        $rawOpens = array_values(array_filter($indicators['open'] ?? [], fn ($v) => ! is_null($v)));
        $firstOpen = ! empty($rawOpens) ? (float) $rawOpens[0] : $close;
        $open = (float) ($meta['regularMarketOpen'] ?? $firstOpen ?: $close);

        $high = (float) ($meta['regularMarketDayHigh'] ?? $close);
        $low = (float) ($meta['regularMarketDayLow'] ?? $close);
        $volume = (int) ($meta['regularMarketVolume'] ?? 0);
        $isCurrency = ($meta['instrumentType'] ?? '') === 'CURRENCY' || $close < 20;
        $decimals = $isCurrency ? 4 : 2;
        $change = round($close - $prevClose, $decimals);
        $pct = $prevClose > 0 ? round(($close - $prevClose) / $prevClose * 100, 2) : 0;

        if ($close <= 0) {
            return null;
        }

        return [
            'price' => $close,
            'change' => $change,
            'pct' => $pct,
            'open' => $open,
            'high' => $high,
            'low' => $low,
            'prev_close' => $prevClose,
            'volume' => $volume,
            'name' => $meta['shortName'] ?? $meta['longName'] ?? null,
            'currency' => $meta['currency'] ?? 'IDR',
            'exchange' => $meta['exchangeName'] ?? 'IDX',
            'market_state' => $meta['marketState'] ?? 'CLOSED',
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // Parse respons chart Yahoo Finance → array candle
    // ─────────────────────────────────────────────────────────────
    private function parseCandles(array $data, bool $isDailyOrLonger = true): array
    {
        $result = $data['chart']['result'][0] ?? null;
        if (! $result) {
            return [];
        }

        $timestamps = $result['timestamp'] ?? [];
        $ohlcv = $result['indicators']['quote'][0] ?? [];

        $opens = $ohlcv['open'] ?? [];
        $highs = $ohlcv['high'] ?? [];
        $lows = $ohlcv['low'] ?? [];
        $closes = $ohlcv['close'] ?? [];
        $volumes = $ohlcv['volume'] ?? [];

        $candles = [];
        $seen = [];
        foreach ($timestamps as $i => $ts) {
            $close = (float) ($closes[$i] ?? 0);
            if ($close <= 0) {
                continue;
            }

            $timeVal = $isDailyOrLonger ? date('Y-m-d', $ts) : (int) $ts;
            if (isset($seen[$timeVal])) {
                continue;
            }
            $seen[$timeVal] = true;

            $candles[] = [
                'time' => $timeVal,
                'open' => (float) ($opens[$i] ?? $close),
                'high' => (float) ($highs[$i] ?? $close),
                'low' => (float) ($lows[$i] ?? $close),
                'close' => $close,
                'volume' => (int) ($volumes[$i] ?? 0),
            ];
        }

        // Pastikan urutan dari lama ke baru
        usort($candles, function ($a, $b) {
            return is_numeric($a['time']) && is_numeric($b['time'])
                ? ($a['time'] <=> $b['time'])
                : strcmp((string) $a['time'], (string) $b['time']);
        });

        return $candles;
    }

    // ─────────────────────────────────────────────────────────────
    // Konversi timeframe → interval & range Yahoo Finance
    // ─────────────────────────────────────────────────────────────
    public function tfToIntervalRange(string $tf): array
    {
        $normalized = trim($tf);
        $upper = strtoupper($normalized);

        return match ($upper) {
            '1M' => ($normalized === '1m') ? ['1m', '1d', false] : ['1wk', '2y', true],
            '1MIN' => ['1m', '1d', false],
            '5M', '5MIN' => ['5m', '5d', false],
            '15M', '15MIN' => ['15m', '5d', false],
            '30M', '30MIN' => ['30m', '1mo', false],
            '1J', '60M', '1HOUR' => ['60m', '1mo', false],
            '1H' => ($normalized === '1h') ? ['60m', '1mo', false] : ['1d', '1y', true],
            '1D', 'DAILY' => ['1d', '1y', true],
            '1W', '1WK', 'WEEKLY' => ['1wk', '5y', true],
            '1B', '1MO', 'MONTHLY' => ['1mo', '10y', true],
            '1T', '1Y', 'YEARLY' => ['1mo', '5y', true],
            default => ['1d', '1y', true],
        };
    }
}
