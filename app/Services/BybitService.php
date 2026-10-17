<?php

namespace App\Services;

use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * BybitService
 *
 * Layanan integrasi Bybit V5 API untuk kuotasi, candle, dan spread pasangan Forex & Komoditas.
 * API Key & Secret tersimpan aman di backend (.env) dan tidak pernah diekspos ke frontend.
 */
class BybitService
{
    private string $apiKey;
    private string $apiSecret;
    private string $baseUrl;

    public function __construct()
    {
        $this->apiKey    = config('services.bybit.key', '');
        $this->apiSecret = config('services.bybit.secret', '');
        $this->baseUrl   = rtrim(config('services.bybit.base_url', 'https://api.bybit.com'), '/');
    }

    /**
     * Cek apakah API Bybit telah dikonfigurasi.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->apiKey) && ! empty($this->apiSecret);
    }

    /**
     * Ambil kuotasi harga, spread, dan bid/ask dari Bybit V5 Market Tickers.
     * Cache 60 detik untuk performa dan menghindari rate limit.
     */
    public function quote(string $pair): ?array
    {
        $symbolClean = strtoupper(str_replace(['/', '-', ' '], '', $pair));
        $cacheKey = "bybit_quote_{$symbolClean}";

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        if (! $this->isConfigured()) {
            return null;
        }

        // Coba beberapa variasi simbol yang didukung Bybit (misal EURUSD, EURUSDT, XAUUSD, XAUUSDT)
        $candidates = array_unique([
            $symbolClean,
            $symbolClean . 'T', // e.g. XAUUSDT jika XAUUSD
            str_replace('USD', 'USDT', $symbolClean),
        ]);

        foreach ($candidates as $cand) {
            foreach (['linear', 'spot'] as $category) {
                try {
                    $timestamp = (string) (int) (microtime(true) * 1000);
                    $headers = [
                        'X-BAPI-API-KEY'     => $this->apiKey,
                        'X-BAPI-TIMESTAMP'   => $timestamp,
                        'X-BAPI-RECV-WINDOW' => '5000',
                    ];

                    $resp = Http::withHeaders($headers)
                        ->timeout(4)
                        ->get("{$this->baseUrl}/v5/market/tickers", [
                            'category' => $category,
                            'symbol'   => $cand,
                        ]);

                    if (! $resp->successful()) {
                        continue;
                    }

                    $data = $resp->json();
                    if (($data['retCode'] ?? -1) !== 0) {
                        continue;
                    }

                    $list = $data['result']['list'] ?? [];
                    if (empty($list)) {
                        continue;
                    }

                    $parsed = $this->parseTicker($symbolClean, $list[0]);
                    if ($parsed) {
                        Cache::put($cacheKey, $parsed, 60);
                        return $parsed;
                    }
                } catch (\Throwable $e) {
                    // Fallback tenang tanpa memaparkan kunci rahasia
                    Log::debug("Bybit quote error [{$cand}]: " . $e->getMessage());
                }
            }
        }

        return null;
    }

    /**
     * Ambil data candlestick dari Bybit V5 Market Kline.
     */
    public function getCandles(string $pair, string $interval = 'D'): array
    {
        $symbolClean = strtoupper(str_replace(['/', '-', ' '], '', $pair));
        $cacheKey = "bybit_candles_{$symbolClean}_{$interval}";

        $bybitInterval = match (strtoupper($interval)) {
            '1W', 'W'  => 'W',
            '1M', 'M'  => 'M',
            '60', '1H' => '60',
            default    => 'D',
        };

        return Cache::remember($cacheKey, 21600, function () use ($symbolClean, $bybitInterval) {
            if (! $this->isConfigured()) {
                return [];
            }

            $candidates = array_unique([
                $symbolClean,
                str_replace('USD', 'USDT', $symbolClean),
            ]);

            foreach ($candidates as $cand) {
                foreach (['linear', 'spot'] as $category) {
                    try {
                        $resp = Http::timeout(5)->get("{$this->baseUrl}/v5/market/kline", [
                            'category' => $category,
                            'symbol'   => $cand,
                            'interval' => $bybitInterval,
                            'limit'    => 200,
                        ]);

                        if (! $resp->successful()) continue;
                        $data = $resp->json();
                        if (($data['retCode'] ?? -1) !== 0) continue;

                        $rawList = $data['result']['list'] ?? [];
                        if (empty($rawList)) continue;

                        // Bybit mengembalikan kline dari terbaru ke terlama; urutkan asc
                        $sorted = array_reverse($rawList);

                        return array_map(function ($k) {
                            return [
                                'time'   => (int) ($k[0] / 1000), // Unix timestamp detik
                                'open'   => (float) $k[1],
                                'high'   => (float) $k[2],
                                'low'    => (float) $k[3],
                                'close'  => (float) $k[4],
                                'volume' => (float) ($k[5] ?? 0),
                            ];
                        }, $sorted);
                    } catch (\Throwable $e) {
                        Log::debug("Bybit kline error [{$cand}]: " . $e->getMessage());
                    }
                }
            }

            return [];
        });
    }

    /**
     * Parse ticker dari response Bybit ke struktur standar pasar forex aplikasi.
     */
    private function parseTicker(string $symbolClean, array $item): ?array
    {
        $lastPrice = isset($item['lastPrice']) && is_numeric($item['lastPrice']) ? (float) $item['lastPrice'] : null;
        if ($lastPrice === null || $lastPrice <= 0) {
            return null;
        }

        $isJpy = str_contains($symbolClean, 'JPY');
        $isMetal = str_starts_with($symbolClean, 'XAU') || str_starts_with($symbolClean, 'XAG');
        $decimals = $isMetal ? 2 : ($isJpy ? 3 : 5);
        $pipSize = ($isJpy || $isMetal) ? 0.01 : 0.0001;

        $providerSymbol = strlen($symbolClean) === 6
            ? substr($symbolClean, 0, 3) . '/' . substr($symbolClean, 3)
            : $symbolClean;

        $prevPrice = isset($item['prevPrice24h']) && is_numeric($item['prevPrice24h']) ? (float) $item['prevPrice24h'] : $lastPrice;
        $change = round($lastPrice - $prevPrice, $decimals);
        $pct = isset($item['price24hPcnt']) && is_numeric($item['price24hPcnt'])
            ? round(((float) $item['price24hPcnt']) * 100, 2)
            : ($prevPrice > 0 ? round(($change / $prevPrice) * 100, 2) : 0);

        $changePips = $pipSize > 0 ? round($change / $pipSize, 1) : 0;

        $bid = isset($item['bid1Price']) && is_numeric($item['bid1Price']) && (float) $item['bid1Price'] > 0
            ? (float) $item['bid1Price']
            : null;
        $ask = isset($item['ask1Price']) && is_numeric($item['ask1Price']) && (float) $item['ask1Price'] > 0
            ? (float) $item['ask1Price']
            : null;

        $spread = ($bid !== null && $ask !== null && $pipSize > 0)
            ? round(($ask - $bid) / $pipSize, 1)
            : null;

        $high = isset($item['highPrice24h']) && is_numeric($item['highPrice24h']) ? (float) $item['highPrice24h'] : $lastPrice;
        $low = isset($item['lowPrice24h']) && is_numeric($item['lowPrice24h']) ? (float) $item['lowPrice24h'] : $lastPrice;

        return [
            'symbol'          => $symbolClean,
            'provider_symbol' => $providerSymbol,
            'price'           => $lastPrice,
            'change'          => $change,
            'pct'             => $pct,
            'change_pips'     => $changePips,
            'open'            => $prevPrice,
            'high'            => $high,
            'low'             => $low,
            'prev_close'      => $prevPrice,
            'bid'             => $bid,
            'ask'             => $ask,
            'spread'          => $spread,
            'decimals'        => $decimals,
            'pip_size'        => $pipSize,
            'data_source'     => 'delayed',
            'badge_label'     => 'Tertunda ~15 mnt',
            'updated_at'      => now()->toDateTimeString(),
            'is_market_open'  => ! now()->isWeekend(),
            'is_simulated'    => false,
        ];
    }
}
