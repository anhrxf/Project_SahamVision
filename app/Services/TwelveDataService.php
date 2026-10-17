<?php

namespace App\Services;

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
        $this->apiKey  = config('services.twelvedata.key', '');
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
        if (! $this->isConfigured()) return null;

        $tdSymbol = $this->toTdSymbol($symbol);
        $cacheKey = "td_quote_{$tdSymbol}";

        return Cache::remember($cacheKey, 300, function () use ($tdSymbol, $symbol) {
            try {
                $resp = Http::timeout(10)->get("{$this->baseUrl}/quote", [
                    'symbol'   => $tdSymbol,
                    'apikey'   => $this->apiKey,
                    'dp'       => 2,      // decimal places
                ]);

                if (! $resp->successful()) return null;

                $data = $resp->json();

                if (isset($data['status']) && $data['status'] === 'error') {
                    Log::warning("TwelveData quote error [{$symbol}]: " . ($data['message'] ?? 'unknown'));
                    return null;
                }

                return $this->parseQuote($data);

            } catch (\Throwable $e) {
                Log::error("TwelveData getQuote [{$symbol}]: " . $e->getMessage());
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
        if (! $this->isConfigured() || empty($symbols)) return [];

        $results = [];
        $chunks  = array_chunk($symbols, self::BATCH_SIZE);

        foreach ($chunks as $chunk) {
            $tdSymbols = array_map([$this, 'toTdSymbol'], $chunk);
            $joined    = implode(',', $tdSymbols);
            $cacheKey  = 'td_batch_' . md5($joined);

            $batch = Cache::remember($cacheKey, 300, function () use ($joined) {
                try {
                    $resp = Http::timeout(15)->get("{$this->baseUrl}/quote", [
                        'symbol' => $joined,
                        'apikey' => $this->apiKey,
                        'dp'     => 2,
                    ]);

                    if (! $resp->successful()) return [];
                    return $resp->json();

                } catch (\Throwable $e) {
                    Log::error("TwelveData getBatchQuotes: " . $e->getMessage());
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
                    if (! is_array($quoteData)) continue;
                    if (isset($quoteData['status']) && $quoteData['status'] === 'error') continue;

                    $parsed = $this->parseQuote($quoteData);
                    if (! $parsed) continue;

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
        if (! $this->isConfigured()) return [];

        $tdSymbol  = $this->toTdSymbol($symbol);
        $interval  = $this->tfToInterval($tf);
        $outputSize = ($tf === '1D') ? 250 : 104; // ~1 tahun untuk daily, ~2 tahun untuk weekly/monthly
        $cacheTime = ($tf === '1D') ? 900 : 3600;  // 15 mnt / 1 jam
        $cacheKey  = "td_candle_{$tdSymbol}_{$tf}";

        return Cache::remember($cacheKey, $cacheTime, function () use ($tdSymbol, $interval, $outputSize) {
            try {
                $resp = Http::timeout(20)->get("{$this->baseUrl}/time_series", [
                    'symbol'      => $tdSymbol,
                    'interval'    => $interval,
                    'outputsize'  => $outputSize,
                    'apikey'      => $this->apiKey,
                    'dp'          => 2,
                    'order'       => 'ASC',     // candle dari lama ke baru
                    'timezone'    => 'Asia/Jakarta',
                ]);

                if (! $resp->successful()) return [];

                $data = $resp->json();

                if (isset($data['status']) && $data['status'] === 'error') {
                    Log::warning("TwelveData candles error [{$tdSymbol}]: " . ($data['message'] ?? 'unknown'));
                    return [];
                }

                $values = $data['values'] ?? [];
                return array_map(fn($c) => [
                    'time'   => substr($c['datetime'], 0, 10), // ambil tanggal saja
                    'open'   => (float) $c['open'],
                    'high'   => (float) $c['high'],
                    'low'    => (float) $c['low'],
                    'close'  => (float) $c['close'],
                    'volume' => isset($c['volume']) ? (int) $c['volume'] : 0,
                ], $values);

            } catch (\Throwable $e) {
                Log::error("TwelveData getCandles [{$tdSymbol}]: " . $e->getMessage());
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
        if (! $this->isConfigured()) return [];

        return Cache::remember('td_idx_symbols', 86400, function () {
            try {
                $resp = Http::timeout(30)->get("{$this->baseUrl}/stocks", [
                    'exchange' => 'IDX',
                    'apikey'   => $this->apiKey,
                ]);

                if (! $resp->successful()) return [];
                $data = $resp->json();
                return array_column($data['data'] ?? [], 'symbol');

            } catch (\Throwable $e) {
                Log::error("TwelveData getIdxSymbols: " . $e->getMessage());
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
            '1W'    => '1week',
            '1M'    => '1month',
            default => '1day',
        };
    }

    // ─────────────────────────────────────────────────────────────
    // Parse response quote Twelve Data → format internal
    // ─────────────────────────────────────────────────────────────
    private function parseQuote(array $data): ?array
    {
        if (empty($data) || ! isset($data['close'])) return null;

        $close     = (float) ($data['close']     ?? 0);
        $open      = (float) ($data['open']      ?? $close);
        $high      = (float) ($data['high']      ?? $close);
        $low       = (float) ($data['low']       ?? $close);
        $prevClose = (float) ($data['previous_close'] ?? $close);
        $change    = round($close - $prevClose, 2);
        $pct       = $prevClose > 0 ? round($change / $prevClose * 100, 2) : 0;

        return [
            'price'        => $close,
            'change'       => $change,
            'pct'          => $pct,
            'open'         => $open,
            'high'         => $high,
            'low'          => $low,
            'prev_close'   => $prevClose,
            'volume'       => (int) ($data['volume'] ?? 0),
            'name'         => $data['name'] ?? null,
            'exchange'     => $data['exchange'] ?? 'IDX',
            'timestamp'    => $data['timestamp'] ?? null,
            'is_market_open' => ($data['is_market_open'] ?? false),
        ];
    }
}
