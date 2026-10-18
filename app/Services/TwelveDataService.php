<?php

namespace App\Services;

use App\Models\Stock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * TwelveDataService
 *
 * Wrapper untuk Twelve Data API (https://twelvedata.com).
 * Mendukung: quote, time_series (candle), batch quote.
 *
 * Tier gratis: 800 request/hari, 8 request/menit.
 * Saham BEI memakai suffix .JK (contoh: BBCA.JK).
 * IHSG memakai simbol: COMPOSITE:IDX
 *
 * Cache:
 *  - Quote      : 5 menit  (data delay ~15 mnt dari bursa)
 *  - Candle 1D  : 15 menit
 *  - Candle 1W/1M: 1 jam
 */
class TwelveDataService
{
    private string $apiKey;

    private string $baseUrl;

    // Batas aman: jaga request agar tidak melebihi quota gratis
    private const BATCH_SIZE = 50; // max simbol per request batch

    public function __construct()
    {
        $this->apiKey = config('services.twelvedata.key', '');
        $this->baseUrl = rtrim(config('services.twelvedata.base_url', 'https://api.twelvedata.com'), '/');
    }

    /** Cek apakah API key telah dikonfigurasi */
    public function isConfigured(): bool
    {
        return ! empty($this->apiKey) && $this->apiKey !== 'your_api_key_here';
    }

    /**
     * Ambil satu quote dari Twelve Data.
     * Return array ['price','change','pct','open','high','low','prev_close','volume'] atau null jika gagal.
     */
    public function getQuote(string $symbol): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $tdSymbol = $this->toTdSymbol($symbol);
        $cacheKey = "td_quote_{$tdSymbol}";

        return Cache::remember($cacheKey, 300, function () use ($tdSymbol, $symbol) {
            try {
                $resp = Http::timeout(10)->get("{$this->baseUrl}/quote", [
                    'symbol' => $tdSymbol,
                    'apikey' => $this->apiKey,
                    'dp' => 2,      // decimal places
                ]);

                if (! $resp->successful()) {
                    return null;
                }

                $data = $resp->json();

                if (isset($data['status']) && $data['status'] === 'error') {
                    Log::warning("TwelveData quote error [{$symbol}]: ".($data['message'] ?? 'unknown'));

                    return null;
                }

                return $this->parseQuote($data);

            } catch (\Throwable $e) {
                Log::error("TwelveData getQuote [{$symbol}]: ".$e->getMessage());

                return null;
            }
        });
    }

    /**
     * Ambil banyak quote sekaligus (batch).
     * $symbols: array simbol internal (BBCA.JK, BMRI.JK, dll.)
     * Return: ['BBCA.JK' => [...quote...], ...]
     */
    public function getBatchQuotes(array $symbols): array
    {
        if (! $this->isConfigured() || empty($symbols)) {
            return [];
        }

        $results = [];
        $chunks = array_chunk($symbols, self::BATCH_SIZE);

        foreach ($chunks as $chunk) {
            $tdSymbols = array_map([$this, 'toTdSymbol'], $chunk);
            $joined = implode(',', $tdSymbols);
            $cacheKey = 'td_batch_'.md5($joined);

            $batch = Cache::remember($cacheKey, 300, function () use ($joined) {
                try {
                    $resp = Http::timeout(15)->get("{$this->baseUrl}/quote", [
                        'symbol' => $joined,
                        'apikey' => $this->apiKey,
                        'dp' => 2,
                    ]);

                    if (! $resp->successful()) {
                        return [];
                    }

                    return $resp->json();

                } catch (\Throwable $e) {
                    Log::error('TwelveData getBatchQuotes: '.$e->getMessage());

                    return [];
                }
            });

            // Jika satu simbol, API langsung return objek; jika banyak, return map keyed by symbol
            if (isset($batch['symbol'])) {
                // Single result
                $parsed = $this->parseQuote($batch);
                if ($parsed) {
                    $origSymbol = $chunk[0];
                    $results[$origSymbol] = $parsed;
                }
            } else {
                // Multiple results: keyed by TD symbol (misal "BBCA:IDX")
                foreach ($batch as $tdKey => $quoteData) {
                    if (! is_array($quoteData)) {
                        continue;
                    }
                    if (isset($quoteData['status']) && $quoteData['status'] === 'error') {
                        continue;
                    }

                    $parsed = $this->parseQuote($quoteData);
                    if (! $parsed) {
                        continue;
                    }

                    // Cari simbol original yang cocok
                    foreach ($chunk as $origSymbol) {
                        $td = $this->toTdSymbol($origSymbol);
                        if (strtoupper($td) === strtoupper($tdKey) || strtoupper($tdKey) === strtoupper(str_replace('.JK', ':IDX', $origSymbol))) {
                            $results[$origSymbol] = $parsed;
                            break;
                        }
                    }
                }
            }
        }

        return $results;
    }

    /**
     * Ambil candle OHLCV (time series) untuk satu simbol.
     * $tf: '1D', '1W', '1M'
     * Return array candle [['time','open','high','low','close','volume'], ...]
     */
    public function getCandles(string $symbol, string $tf = '1D'): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $tdSymbol = $this->toTdSymbol($symbol);
        $interval = $this->tfToInterval($tf);
        $outputSize = ($tf === '1D') ? 250 : 104; // ~1 tahun untuk daily, ~2 tahun untuk weekly/monthly
        $cacheTime = ($tf === '1D') ? 21600 : 3600; // 6 jam untuk daily (sesuai spesifikasi), 1 jam untuk weekly/monthly
        $cacheKey = "td_candle_{$tdSymbol}_{$tf}";

        return Cache::remember($cacheKey, $cacheTime, function () use ($tdSymbol, $interval, $outputSize) {
            try {
                $resp = Http::timeout(20)->get("{$this->baseUrl}/time_series", [
                    'symbol' => $tdSymbol,
                    'interval' => $interval,
                    'outputsize' => $outputSize,
                    'apikey' => $this->apiKey,
                    'dp' => 2,
                    'order' => 'ASC',     // candle dari lama ke baru
                    'timezone' => 'Asia/Jakarta',
                ]);

                if (! $resp->successful()) {
                    return [];
                }

                $data = $resp->json();

                if (isset($data['status']) && $data['status'] === 'error') {
                    Log::warning("TwelveData candles error [{$tdSymbol}]: ".($data['message'] ?? 'unknown'));

                    return [];
                }

                $values = $data['values'] ?? [];

                return array_map(fn ($c) => [
                    'time' => substr($c['datetime'], 0, 10), // ambil tanggal saja
                    'open' => (float) $c['open'],
                    'high' => (float) $c['high'],
                    'low' => (float) $c['low'],
                    'close' => (float) $c['close'],
                    'volume' => isset($c['volume']) ? (int) $c['volume'] : 0,
                ], $values);

            } catch (\Throwable $e) {
                Log::error("TwelveData getCandles [{$tdSymbol}]: ".$e->getMessage());

                return [];
            }
        });
    }

    /**
     * Ambil daftar simbol yang didukung Twelve Data untuk bursa IDX.
     * Dipakai untuk verifikasi apakah suatu saham tersedia.
     * Cache 24 jam.
     */
    public function getIdxSymbols(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        return Cache::remember('td_idx_symbols', 86400, function () {
            try {
                $resp = Http::timeout(30)->get("{$this->baseUrl}/stocks", [
                    'exchange' => 'IDX',
                    'apikey' => $this->apiKey,
                ]);

                if (! $resp->successful()) {
                    return [];
                }
                $data = $resp->json();

                return array_column($data['data'] ?? [], 'symbol');

            } catch (\Throwable $e) {
                Log::error('TwelveData getIdxSymbols: '.$e->getMessage());

                return [];
            }
        });
    }

    // ─────────────────────────────────────────────────────────────
    // Konversi simbol internal → format Twelve Data
    // BBCA.JK  → BBCA:IDX
    // IHSG     → COMPOSITE:IDX
    // ─────────────────────────────────────────────────────────────
    public function toTdSymbol(string $symbol): string
    {
        $upper = strtoupper(trim($symbol));

        if ($upper === 'IHSG' || $upper === '^JKSE') {
            return 'COMPOSITE:IDX';
        }

        // Forex pairs (e.g. EUR/USD) and commodities (e.g. XAU/USD) — pass directly
        if (str_contains($upper, '/')) {
            return $upper;
        }

        // Hapus suffix .JK lalu tambah exchange IDX
        $code = str_replace('.JK', '', $upper);

        return "{$code}:IDX";
    }

    // ─────────────────────────────────────────────────────────────
    // Konversi timeframe internal → interval Twelve Data
    // ─────────────────────────────────────────────────────────────
    private function tfToInterval(string $tf): string
    {
        return match (strtoupper($tf)) {
            '1W' => '1week',
            '1M' => '1month',
            default => '1day',
        };
    }

    // ─────────────────────────────────────────────────────────────
    // Parse response quote Twelve Data → format internal
    // ─────────────────────────────────────────────────────────────
    // ─────────────────────────────────────────────────────────────
    // Forex & Commodities (Tahap 3)
    // ─────────────────────────────────────────────────────────────

    public function checkRateLimit(): bool
    {
        $blockedUntil = Cache::get('twelvedata_blocked_until');
        if ($blockedUntil && now()->timestamp < $blockedUntil) {
            return false;
        }

        $minuteKey = 'td_rate_limit_'.now()->format('YmdHi');
        $credits = (int) Cache::get($minuteKey, 0);
        $maxCredits = (int) config('services.twelvedata.credits_per_minute', 8);

        return $credits < $maxCredits;
    }

    public function incrementRateLimit(): void
    {
        $minuteKey = 'td_rate_limit_'.now()->format('YmdHi');
        $credits = (int) Cache::get($minuteKey, 0);
        Cache::put($minuteKey, $credits + 1, 120);
    }

    public function forexPairs(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget('td_all_forex_pairs');
        }

        return Cache::remember('td_all_forex_pairs', 86400, function () {
            try {
                $params = [];
                if ($this->apiKey) {
                    $params['apikey'] = $this->apiKey;
                }
                $resp = Http::timeout(20)->get("{$this->baseUrl}/forex_pairs", $params);
                if ($resp->successful()) {
                    $data = $resp->json();

                    return $data['data'] ?? [];
                }
            } catch (\Throwable $e) {
                Log::warning('TwelveData forexPairs fetch failed: '.$e->getMessage());
            }

            return [];
        });
    }

    public function commodities(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget('td_all_commodities');
        }

        return Cache::remember('td_all_commodities', 86400, function () {
            try {
                $params = [];
                if ($this->apiKey) {
                    $params['apikey'] = $this->apiKey;
                }
                $resp = Http::timeout(20)->get("{$this->baseUrl}/commodities", $params);
                if ($resp->successful()) {
                    $data = $resp->json();

                    return $data['data'] ?? [];
                }
            } catch (\Throwable $e) {
                Log::warning('TwelveData commodities fetch failed: '.$e->getMessage());
            }

            return [];
        });
    }

    public function quote(string $pair): array
    {
        $pairClean = strtoupper(trim($pair));
        $providerSymbol = str_contains($pairClean, '/')
            ? $pairClean
            : (strlen($pairClean) === 6 ? substr($pairClean, 0, 3).'/'.substr($pairClean, 3) : $pairClean);

        $cacheKey = 'td_quote_'.str_replace('/', '_', $providerSymbol);

        // Jika ada di cache dan masih valid
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        if (! $this->isConfigured() || ! $this->checkRateLimit()) {
            return $this->getEstimateQuote($providerSymbol);
        }

        try {
            $this->incrementRateLimit();
            $resp = Http::timeout(10)->get("{$this->baseUrl}/quote", [
                'symbol' => $providerSymbol,
                'apikey' => $this->apiKey,
            ]);

            if ($resp->status() === 429) {
                Cache::put('twelvedata_blocked_until', now()->addSeconds(60)->timestamp, 60);
                Log::warning("TwelveData 429 rate limit [{$providerSymbol}], falling back to estimate.");

                return $this->getEstimateQuote($providerSymbol);
            }

            if (in_array($resp->status(), [401, 403, 404]) || ! $resp->successful()) {
                Log::warning("TwelveData HTTP {$resp->status()} [{$providerSymbol}], falling back to estimate.");

                return $this->getEstimateQuote($providerSymbol);
            }

            $data = $resp->json();

            if (isset($data['status']) && $data['status'] === 'error') {
                $code = (int) ($data['code'] ?? 0);
                if ($code === 429) {
                    Cache::put('twelvedata_blocked_until', now()->addSeconds(60)->timestamp, 60);
                }
                Log::warning("TwelveData quote error [{$providerSymbol}]: ".($data['message'] ?? ''));

                return $this->getEstimateQuote($providerSymbol);
            }

            $parsed = $this->parseForexQuote($providerSymbol, $data);
            if ($parsed) {
                Cache::put($cacheKey, $parsed, 60);

                return $parsed;
            }

            return $this->getEstimateQuote($providerSymbol);
        } catch (\Throwable $e) {
            Log::error("TwelveData quote exception [{$providerSymbol}]: ".$e->getMessage());

            return $this->getEstimateQuote($providerSymbol);
        }
    }

    private function parseForexQuote(string $providerSymbol, array $data): ?array
    {
        if (empty($data) || ! isset($data['close'])) {
            return null;
        }

        $symbolClean = str_replace('/', '', $providerSymbol);
        $isJpy = str_contains($providerSymbol, 'JPY');
        $isMetal = str_starts_with($providerSymbol, 'XAU') || str_starts_with($providerSymbol, 'XAG');

        $decimals = $isMetal ? 2 : ($isJpy ? 3 : 5);
        $pipSize = ($isJpy || $isMetal) ? 0.01 : 0.0001;

        $close = (float) $data['close'];
        $open = (float) ($data['open'] ?? $close);
        $high = (float) ($data['high'] ?? $close);
        $low = (float) ($data['low'] ?? $close);
        $prevClose = (float) ($data['previous_close'] ?? $close);

        $change = round($close - $prevClose, $decimals);
        $pct = $prevClose > 0 ? round(($change / $prevClose) * 100, 2) : 0;
        $changePips = $pipSize > 0 ? round($change / $pipSize, 1) : 0;

        $bid = isset($data['bid']) && is_numeric($data['bid']) ? (float) $data['bid'] : null;
        $ask = isset($data['ask']) && is_numeric($data['ask']) ? (float) $data['ask'] : null;
        $spread = ($bid !== null && $ask !== null && $pipSize > 0) ? round(($ask - $bid) / $pipSize, 1) : null;

        $isMarketOpen = ! now()->isWeekend();

        return [
            'symbol' => $symbolClean,
            'provider_symbol' => $providerSymbol,
            'price' => $close,
            'change' => $change,
            'pct' => $pct,
            'change_pips' => $changePips,
            'open' => $open,
            'high' => $high,
            'low' => $low,
            'prev_close' => $prevClose,
            'bid' => $bid,
            'ask' => $ask,
            'spread' => $spread,
            'decimals' => $decimals,
            'pip_size' => $pipSize,
            'data_source' => 'delayed',
            'badge_label' => 'Tertunda ~15 mnt',
            'updated_at' => now()->toDateTimeString(),
            'is_market_open' => $isMarketOpen,
        ];
    }

    /**
     * Fallback quote dari data DB terakhir — tanpa feed live.
     * Ditandai sebagai 'estimate' bukan 'simulated'.
     */
    public function getEstimateQuote(string $providerSymbol): array
    {
        $symbolClean = str_replace('/', '', $providerSymbol);
        $isJpy = str_contains($providerSymbol, 'JPY');
        $isMetal = str_starts_with($providerSymbol, 'XAU') || str_starts_with($providerSymbol, 'XAG');

        $decimals = $isMetal ? 2 : ($isJpy ? 3 : 5);
        $pipSize = ($isJpy || $isMetal) ? 0.01 : 0.0001;

        $stock = Stock::where('provider_symbol', $providerSymbol)
            ->orWhere('symbol', $symbolClean)
            ->first();

        $basePrice = $stock && $stock->last_price > 0 ? (float) $stock->last_price : null;

        if (! $basePrice) {
            $basePrice = match ($symbolClean) {
                'EURUSD' => 1.08500,
                'GBPUSD' => 1.29500,
                'USDJPY' => 153.400,
                'AUDUSD' => 0.65500,
                'USDCAD' => 1.38500,
                'USDCHF' => 0.86500,
                'NZDUSD' => 0.59800,
                'EURGBP' => 0.85400,
                'EURJPY' => 165.200,
                'GBPJPY' => 198.500,
                'XAUUSD' => 2680.50,
                'XAGUSD' => 31.40,
                default => ($isMetal ? 2500.00 : ($isJpy ? 150.000 : 1.10000)),
            };
        }

        $change = 0.00000;
        $pct = 0.00;
        $changePips = 0.0;
        $prevClose = $basePrice;

        if ($stock && $stock->change !== null) {
            $change = (float) $stock->change;
            $pct = (float) $stock->change_pct;
            $changePips = $pipSize > 0 ? round($change / $pipSize, 1) : 0;
            $prevClose = (float) ($stock->prev_close ?? $basePrice);
        }

        $spreadPips = $isMetal ? 3.0 : ($isJpy ? 1.5 : 1.2);
        $halfSpread = ($spreadPips * $pipSize) / 2;
        $bid = round($basePrice - $halfSpread, $decimals);
        $ask = round($basePrice + $halfSpread, $decimals);
        $spread = $spreadPips;

        $isMarketOpen = ! now()->isWeekend();

        return [
            'symbol' => $symbolClean,
            'provider_symbol' => $providerSymbol,
            'price' => $basePrice,
            'change' => $change,
            'pct' => $pct,
            'change_pips' => $changePips,
            'open' => $basePrice,
            'high' => round($basePrice + ($halfSpread * 4), $decimals),
            'low' => round($basePrice - ($halfSpread * 4), $decimals),
            'prev_close' => $prevClose,
            'bid' => $bid,
            'ask' => $ask,
            'spread' => $spread,
            'decimals' => $decimals,
            'pip_size' => $pipSize,
            'data_source' => 'estimate',
            'badge_label' => 'Estimasi',
            'updated_at' => now()->toDateTimeString(),
            'is_market_open' => $isMarketOpen,
        ];
    }
}
