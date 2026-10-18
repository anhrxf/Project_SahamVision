<?php

namespace App\Console\Commands;

use App\Services\GoApiService;
use App\Services\MarketDataManager;
use App\Services\YahooFinanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MarketHealthCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'market:health';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Periksa status konektivitas, latensi, dan kuota provider data pasar (Yahoo Finance, GoAPI, DB)';

    /**
     * Execute the console command.
     */
    public function handle(
        YahooFinanceService $yahoo,
        GoApiService $goapi,
        MarketDataManager $mdm,
    ): int {
        $this->info('Memeriksa kesehatan konektivitas data pasar SahamVision Pro...');
        $this->newLine();

        $rows = [];

        // 1. Yahoo Finance
        $startYf = microtime(true);
        $yfStatus = 'ERROR';
        $yfNotes = '';
        try {
            $quote = $yahoo->getQuote('BBCA', 5);
            $elapsedYf = round((microtime(true) - $startYf) * 1000);
            if ($quote && ! empty($quote['price']) && $quote['price'] > 0) {
                $yfStatus = '<fg=green>OK</>';
                $yfNotes = 'Sample: BBCA Rp '.number_format($quote['price']);
            } else {
                $yfStatus = '<fg=yellow>DEGRADED</>';
                $yfNotes = 'Gagal mem-parse respon';
            }
        } catch (\Throwable $e) {
            $elapsedYf = round((microtime(true) - $startYf) * 1000);
            $yfStatus = '<fg=red>FAIL</>';
            $yfNotes = substr($e->getMessage(), 0, 50);
        }
        $rows[] = ['Yahoo Finance', $yfStatus, "{$elapsedYf} ms", $yfNotes];

        // 2. GoAPI
        $startGo = microtime(true);
        $goStatus = 'NOT CONFIGURED';
        $goNotes = '';
        $quota = $goapi->getQuotaStatus();

        if (! $quota['has_key']) {
            $elapsedGo = 0;
            $goStatus = '<fg=gray>NOT CONFIGURED</>';
            $goNotes = 'GOAPI_KEY belum diisi di .env';
        } elseif ($quota['circuit_open']) {
            $elapsedGo = 0;
            $goStatus = '<fg=yellow>CIRCUIT OPEN</>';
            $goNotes = 'Circuit breaker aktif (401/403/429)';
        } else {
            try {
                // Test endpoint ringan /companies atau profile
                $startReq = microtime(true);
                $resp = Http::withHeaders([
                    'X-API-KEY' => config('services.goapi.key'),
                    'Accept' => 'application/json',
                ])->timeout(5)->get(rtrim(config('services.goapi.base_url', 'https://api.goapi.io/stock/idx'), '/').'/companies');
                $elapsedGo = round((microtime(true) - $startReq) * 1000);

                if ($resp->successful()) {
                    $json = $resp->json();
                    $count = $json['data']['count'] ?? count($json['data']['results'] ?? []);
                    $goStatus = '<fg=green>OK</>';
                    $goNotes = "Ditemukan {$count} emiten. RPM: {$quota['rpm_used']}, RPD: {$quota['rpd_used']}";
                } elseif ($resp->status() === 401 || $resp->status() === 403) {
                    $goStatus = '<fg=red>UNAUTHORIZED</>';
                    $goNotes = "HTTP {$resp->status()} - Cek validitas GOAPI_KEY di .env";
                } elseif ($resp->status() === 429) {
                    $goStatus = '<fg=yellow>RATE LIMITED</>';
                    $goNotes = 'HTTP 429 - Kuota tercapai';
                } else {
                    $goStatus = '<fg=yellow>HTTP '.$resp->status().'</>';
                    $goNotes = substr($resp->body(), 0, 40);
                }
            } catch (\Throwable $e) {
                $elapsedGo = round((microtime(true) - $startGo) * 1000);
                $goStatus = '<fg=red>FAIL</>';
                $goNotes = substr($e->getMessage(), 0, 50);
            }
        }
        $rows[] = ['GoAPI (BEI)', $goStatus, ($elapsedGo > 0 ? "{$elapsedGo} ms" : '-'), $goNotes];

        // 3. Database Saham & Riwayat
        $startDb = microtime(true);
        $stockCount = DB::table('stocks')->count();
        $histCount = DB::table('historical_prices')->count();
        $elapsedDb = round((microtime(true) - $startDb) * 1000);
        $dbStatus = ($stockCount > 0) ? '<fg=green>OK</>' : '<fg=yellow>EMPTY</>';
        $dbNotes = "{$stockCount} saham, {$histCount} baris candle historis";
        $rows[] = ['Database (Local)', $dbStatus, "{$elapsedDb} ms", $dbNotes];

        // Tampilkan Tabel
        $this->table(['Provider / Sumber', 'Status', 'Latensi', 'Keterangan'], $rows);

        $this->newLine();
        $this->info('Pemeriksaan selesai. Data API Key tetap aman dan tidak dicetak.');

        return Command::SUCCESS;
    }
}
