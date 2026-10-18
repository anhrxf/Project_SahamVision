<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GoApiService
 *
 * Layanan komunikasi dengan GoAPI untuk data pasar saham BEI / IDX.
 * Mengacu pada dokumentasi resmi di docs/goapi.md.
 *
 * Karakteristik GoAPI:
 * - Autentikasi via header X-API-KEY (bukan query string).
 * - Data bersifat harian (daily), tidak ada tick realtime / intraday candle.
 * - Cocok untuk: profil emiten, index items, broker summary, top gainer/loser,
 *   dan data historis harian (maks 1 tahun per request).
 * - Memiliki circuit breaker & quota tracker lokal di Cache.
 */
class GoApiService
{
    protected ?string $apiKey;

    protected string $baseUrl;

    protected int $timeout;

    public function __construct()
    {
        $this->apiKey = config('services.goapi.key');
        $this->baseUrl = rtrim((string) config('services.goapi.base_url', 'https://api.goapi.io/stock/idx'), '/');
        $this->timeout = (int) config('services.goapi.timeout', 10);
    }

    /**
     * Apakah layanan GoAPI siap dipakai (API key tersedia & circuit breaker tutup).
     */
    public function isAvailable(): bool
    {
        if (empty($this->apiKey)) {
            return false;
        }

        if (Cache::has('goapi_circuit_open')) {
            return false;
        }

        return true;
    }

    /**
     * Apakah API key GoAPI telah dikonfigurasi di environment.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->apiKey);
    }

    /**
     * Endpoint 1: Daftar semua emiten BEI.
     * GET /companies
     * Cache 24 jam.
     */
    public function getCompanies(): ?array
    {
        return Cache::remember('goapi_companies', 86400, function () {
            $resp = $this->request('GET', '/companies');

            return $resp['data'] ?? null;
        });
    }

    /**
     * Endpoint 2: Profil lengkap emiten.
     * GET /{symbol}/profile
     * Cache 24 jam.
     */
    public function getProfile(string $symbol): ?array
    {
        $sym = $this->normalizeSymbol($symbol);
        $cacheKey = 'goapi_profile_'.$sym;

        return Cache::remember($cacheKey, 86400, function () use ($sym) {
            $resp = $this->request('GET', "/{$sym}/profile");

            return $resp['data'] ?? null;
        });
    }

    /**
     * Endpoint 3: Daftar indeks BEI.
     * GET /indices
     * Cache 1 jam.
     */
    public function getIndices(): ?array
    {
        return Cache::remember('goapi_indices', 3600, function () {
            $resp = $this->request('GET', '/indices');

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Endpoint 4: Anggota konstituen indeks (misal LQ45, IDX30, KOMPAS100).
     * GET /index/{idxSymbol}/items
     * Cache 24 jam.
     */
    public function getIndexItems(string $idxSymbol = 'LQ45'): ?array
    {
        $idx = strtoupper(trim($idxSymbol));
        $cacheKey = 'goapi_index_items_'.$idx;

        return Cache::remember($cacheKey, 86400, function () use ($idx) {
            $resp = $this->request('GET', "/index/{$idx}/items");

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Endpoint 5: Harga snapshot saham (maks 50 simbol per request).
     * GET /prices?symbols=A,B,C
     * Cache 30 detik.
     */
    public function getPrices(array $symbols): array
    {
        if (empty($symbols) || ! $this->isAvailable()) {
            return [];
        }

        $cleaned = array_values(array_unique(array_filter(array_map(
            fn ($s) => $this->normalizeSymbol($s),
            $symbols
        ))));

        if (empty($cleaned)) {
            return [];
        }

        $results = [];
        $chunks = array_chunk($cleaned, 50);

        foreach ($chunks as $chunk) {
            $symbolsStr = implode(',', $chunk);
            $cacheKey = 'goapi_prices_'.md5($symbolsStr);

            $data = Cache::remember($cacheKey, 30, function () use ($symbolsStr) {
                $resp = $this->request('GET', '/prices', ['symbols' => $symbolsStr]);

                return $resp['data']['results'] ?? [];
            });

            if (is_array($data)) {
                foreach ($data as $item) {
                    $sym = $item['symbol'] ?? null;
                    if ($sym) {
                        $results[$sym] = $item;
                    }
                }
            }
        }

        return $results;
    }

    /**
     * Endpoint 6: Data historis harian emiten.
     * GET /{symbol}/historical?from=YYYY-MM-DD&to=YYYY-MM-DD
     * GoAPI membatasi maksimal rentang 1 tahun per request.
     * Jika rentang > 365 hari, dipecah per window 12 bulan lalu digabung.
     * Cache 1 jam.
     */
    public function getHistorical(string $symbol, string $from, string $to): array
    {
        $sym = $this->normalizeSymbol($symbol);
        $cacheKey = "goapi_hist_{$sym}_{$from}_{$to}";

        return Cache::remember($cacheKey, 3600, function () use ($sym, $from, $to) {
            $startDate = Carbon::parse($from);
            $endDate = Carbon::parse($to);

            if ($startDate->gt($endDate)) {
                return [];
            }

            $allResults = [];
            $currentStart = $startDate->copy();

            while ($currentStart->lte($endDate)) {
                $currentEnd = $currentStart->copy()->addDays(364);
                if ($currentEnd->gt($endDate)) {
                    $currentEnd = $endDate->copy();
                }

                $resp = $this->request('GET', "/{$sym}/historical", [
                    'from' => $currentStart->format('Y-m-d'),
                    'to' => $currentEnd->format('Y-m-d'),
                ]);

                $items = $resp['data']['results'] ?? [];
                if (is_array($items) && ! empty($items)) {
                    foreach ($items as $item) {
                        $allResults[] = $item;
                    }
                }

                $currentStart = $currentEnd->copy()->addDay();
            }

            // Urutkan dari terlama ke terbaru (ascending date)
            usort($allResults, function ($a, $b) {
                return strcmp($a['date'] ?? '', $b['date'] ?? '');
            });

            return $allResults;
        });
    }

    /**
     * Endpoint 7: Saham trending.
     * GET /trending
     * Cache 60 detik.
     */
    public function getTrending(): ?array
    {
        return Cache::remember('goapi_trending', 60, function () {
            $resp = $this->request('GET', '/trending');

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Endpoint 8: Top Gainer harian.
     * GET /top_gainer
     * Cache 60 detik.
     */
    public function getTopGainer(): ?array
    {
        return Cache::remember('goapi_top_gainer', 60, function () {
            $resp = $this->request('GET', '/top_gainer');

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Endpoint 9: Top Loser harian.
     * GET /top_loser
     * Cache 60 detik.
     */
    public function getTopLoser(): ?array
    {
        return Cache::remember('goapi_top_loser', 60, function () {
            $resp = $this->request('GET', '/top_loser');

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Endpoint 10: Daftar broker BEI.
     * GET /brokers
     * Cache 24 jam.
     */
    public function getBrokers(): ?array
    {
        return Cache::remember('goapi_brokers', 86400, function () {
            $resp = $this->request('GET', '/brokers');

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Endpoint 11: Broker Summary (Bandarmologi).
     * GET /{symbol}/broker_summary?date=YYYY-MM-DD&investor=LOCAL|FOREIGN|ALL
     * Cache 15 menit.
     */
    public function getBrokerSummary(string $symbol, ?string $date = null, string $investor = 'ALL'): ?array
    {
        $sym = $this->normalizeSymbol($symbol);
        $date = $date ?: now('Asia/Jakarta')->subDay()->format('Y-m-d');
        $inv = strtoupper($investor);
        if (! in_array($inv, ['LOCAL', 'FOREIGN', 'ALL'], true)) {
            $inv = 'ALL';
        }

        $cacheKey = "goapi_bs_{$sym}_{$date}_{$inv}";

        return Cache::remember($cacheKey, 900, function () use ($sym, $date, $inv) {
            $resp = $this->request('GET', "/{$sym}/broker_summary", [
                'date' => $date,
                'investor' => $inv,
            ]);

            return $resp['data']['results'] ?? null;
        });
    }

    /**
     * Status kuota dan pemakaian GoAPI.
     */
    public function getQuotaStatus(): array
    {
        $minuteKey = 'goapi_rpm_'.now()->format('YmdHi');
        $dayKey = 'goapi_rpd_'.now()->format('Ymd');

        return [
            'has_key' => ! empty($this->apiKey),
            'circuit_open' => Cache::has('goapi_circuit_open'),
            'rpm_used' => (int) Cache::get($minuteKey, 0),
            'rpd_used' => (int) Cache::get($dayKey, 0),
            'available' => $this->isAvailable(),
        ];
    }

    /**
     * Bersihkan kode saham dari suffix seperti .JK atau spasi.
     */
    public function normalizeSymbol(string $symbol): string
    {
        $sym = strtoupper(trim($symbol));
        if (str_ends_with($sym, '.JK')) {
            $sym = substr($sym, 0, -3);
        }

        return $sym;
    }

    /**
     * Eksekusi HTTP request ke GoAPI dengan header X-API-KEY dan proteksi kuota.
     */
    protected function request(string $method, string $path, array $queryParams = []): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $this->recordUsage();

        $url = $this->buildUrl($path);

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $this->apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout($this->timeout)
                ->retry(2, 300, function ($exception, $request) {
                    // Jangan retry pada error client 401/403/404/422
                    if ($exception instanceof RequestException) {
                        $code = $exception->response?->status();

                        return ! in_array($code, [401, 403, 404, 422, 429], true);
                    }

                    return true;
                }, throw: false)
                ->send($method, $url, [
                    'query' => $queryParams,
                ]);

            $status = $response->status();

            // Handle HTTP error yang memicu circuit breaker
            if (in_array($status, [401, 403, 429], true)) {
                $duration = ($status === 429) ? 60 : 300; // 60s jika rate limit, 5m jika auth gagal
                Cache::put('goapi_circuit_open', true, $duration);
                Log::warning("GoAPI returned HTTP {$status}. Circuit breaker diaktifkan selama {$duration}s.");

                return null;
            }

            if (! $response->successful()) {
                Log::warning("GoAPI request gagal [{$status}] {$path}: ".substr($response->body(), 0, 200));

                return null;
            }

            $json = $response->json();
            if (! is_array($json)) {
                return null;
            }

            return $json;

        } catch (\Throwable $e) {
            Log::warning("GoAPI exception pada {$path}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Bangun URL lengkap endpoint GoAPI.
     */
    protected function buildUrl(string $path): string
    {
        $cleanPath = '/'.ltrim($path, '/');

        // Jika baseUrl sudah memiliki suffix /stock/idx dan path juga diawali /stock/idx, hindari duplikasi
        if (str_ends_with($this->baseUrl, '/stock/idx') && str_starts_with($cleanPath, '/stock/idx/')) {
            $cleanPath = substr($cleanPath, 10);
        } elseif (! str_ends_with($this->baseUrl, '/stock/idx') && ! str_starts_with($cleanPath, '/stock/idx')) {
            $cleanPath = '/stock/idx'.$cleanPath;
        }

        return $this->baseUrl.$cleanPath;
    }

    /**
     * Catat pemakaian per menit dan per hari untuk proteksi kuota free trial.
     */
    protected function recordUsage(): void
    {
        $minuteKey = 'goapi_rpm_'.now()->format('YmdHi');
        $dayKey = 'goapi_rpd_'.now()->format('Ymd');

        if (Cache::has($minuteKey)) {
            Cache::increment($minuteKey);
        } else {
            Cache::put($minuteKey, 1, 120);
        }

        if (Cache::has($dayKey)) {
            Cache::increment($dayKey);
        } else {
            Cache::put($dayKey, 1, 90000);
        }
    }
}
