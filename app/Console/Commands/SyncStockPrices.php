<?php

namespace App\Console\Commands;

use App\Models\Stock;
use App\Services\TwelveDataService;
use App\Services\YahooFinanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * php artisan stocks:sync-prices
 *
 * Tarik harga live saham BEI dari Yahoo Finance (batch 50 simbol/request).
 * Kurs USD/IDR dari Twelve Data.
 *
 * Opsi:
 *   --symbols=BBCA,BBRI   simbol tertentu
 *   --watchlist            20 saham watchlist default
 *   --all                  semua saham IDX aktif (default limit=952)
 *   --limit=N              batas jumlah saham
 *   --usd-idr              kurs USD/IDR saja
 */
class SyncStockPrices extends Command
{
    protected $signature = 'stocks:sync-prices
                            {--symbols= : Kode saham dipisah koma (contoh: BBCA,BBRI)}
                            {--limit=952 : Maksimal jumlah saham yang disinkronisasi}
                            {--all : Sinkronisasi semua saham IDX aktif}
                            {--watchlist : Sinkronisasi 20 saham watchlist default}
                            {--usd-idr : Perbarui kurs USD/IDR saja dari Twelve Data}';

    protected $description = 'Sinkronisasi harga semua saham BEI dari Yahoo Finance (batch)';

    private const DEFAULT_WATCHLIST = [
        'BBCA.JK', 'BBRI.JK', 'BMRI.JK', 'BBNI.JK', 'ASII.JK',
        'TLKM.JK', 'GOTO.JK', 'BRIS.JK', 'EXCL.JK', 'TOWR.JK',
        'KLBF.JK', 'UNVR.JK', 'INDF.JK', 'GGRM.JK', 'SIDO.JK',
        'PGAS.JK', 'HRTA.JK', 'ESSA.JK', 'ISAT.JK', 'MAPI.JK',
    ];

    public function __construct(
        private YahooFinanceService $yahooService,
        private TwelveDataService $tdService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ($this->option('usd-idr')) {
            return $this->syncUsdIdr();
        }

        $symbols = $this->resolveSymbols();

        if (empty($symbols)) {
            $this->warn('Tidak ada saham yang akan disinkronisasi.');

            return Command::SUCCESS;
        }

        $total = count($symbols);
        $this->info("Sinkronisasi {$total} saham dari Yahoo Finance (batch 50/request)...");

        $updated = 0;
        $failed = 0;
        $skipped = 0;
        $notFound = 0;

        // Proses per batch 50
        $chunks = array_chunk($symbols, 50);
        $batch = 0;

        foreach ($chunks as $chunk) {
            $batch++;
            $this->line("  Batch {$batch}/".count($chunks).' ('.count($chunk).' saham)...');

            $quotes = $this->yahooService->getBatchQuotes($chunk);

            // Ambil semua stock DB sekaligus untuk chunk ini (satu query)
            $stocks = Stock::whereIn('symbol', $chunk)
                ->get()
                ->keyBy('symbol');

            $updateRows = [];

            foreach ($chunk as $symbol) {
                $quote = $quotes[$symbol] ?? null;
                $stock = $stocks[$symbol] ?? null;

                if (! $stock) {
                    $notFound++;

                    continue;
                }

                if ($stock->data_source === 'verified') {
                    $skipped++;

                    continue;
                }

                if (! $quote || $quote['price'] <= 0) {
                    $failed++;

                    continue;
                }

                $close = $quote['price'];
                $prev = $quote['prev_close'] ?: $close;

                $updateRows[] = [
                    'id' => $stock->id,
                    'current_price' => $close,
                    'previous_close' => $prev,
                    'change_price' => round($close - $prev, 2),
                    'change_percent' => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                    'day_high' => $quote['high'],
                    'day_low' => $quote['low'],
                    'volume' => $quote['volume'],
                    'data_source' => 'delayed',
                    'updated_at' => now()->toDateTimeString(),
                ];

                $updated++;
            }

            // Update batch ke DB (satu query per batch)
            if (! empty($updateRows)) {
                foreach ($updateRows as $row) {
                    $id = $row['id'];
                    unset($row['id']);
                    DB::table('stocks')->where('id', $id)->update($row);
                }
            }

            $this->line('    OK: '.count($updateRows).' diperbarui dari batch ini.');
        }

        // Sinkronisasi USD/IDR sekalian
        $this->syncUsdIdr(silent: false);

        // Bersihkan cache
        Cache::forget('total_active_stocks');
        Cache::forget('market_ticker_cache');
        Cache::forget('search_symbols_cache');

        $this->info("\nSelesai!");
        $this->table(
            ['Status', 'Jumlah'],
            [
                ['Diperbarui (delayed)', $updated],
                ['Dilewati (verified)', $skipped],
                ['Tidak ada di Yahoo', $failed],
                ['Tidak ada di DB', $notFound],
                ['Total', $total],
            ]
        );

        return Command::SUCCESS;
    }

    private function syncUsdIdr(bool $silent = false): int
    {
        if (! $this->tdService->isConfigured()) {
            if (! $silent) {
                $this->warn('Twelve Data API key belum dikonfigurasi — USD/IDR dilewati.');
            }

            return Command::SUCCESS;
        }

        if (! $silent) {
            $this->info('Mengambil kurs USD/IDR dari Twelve Data...');
        }

        $quote = $this->tdService->getQuote('USD/IDR');

        if ($quote && $quote['price'] > 0) {
            Cache::put('live_usdidr', $quote['price'], 600);
            if (! $silent) {
                $this->info('USD/IDR: Rp '.number_format($quote['price'], 0, ',', '.'));
            } else {
                $this->line('  USD/IDR: Rp '.number_format($quote['price'], 0, ',', '.'));
            }
        } else {
            if (! $silent) {
                $this->warn('Gagal mendapatkan kurs USD/IDR.');
            }
        }

        return Command::SUCCESS;
    }

    private function resolveSymbols(): array
    {
        if ($raw = $this->option('symbols')) {
            return array_map(
                fn ($s) => str_contains(strtoupper($s), '.JK') ? strtoupper($s) : strtoupper($s).'.JK',
                array_filter(array_map('trim', explode(',', $raw)))
            );
        }

        if ($this->option('watchlist')) {
            return self::DEFAULT_WATCHLIST;
        }

        // Default dan --all: semua saham IDX aktif
        $limit = max(1, (int) $this->option('limit'));

        return Stock::where('is_active', true)
            ->where('category', 'idx')
            ->whereNotIn('data_source', ['verified'])
            ->orderByDesc('accuracy_rating')
            ->limit($limit)
            ->pluck('symbol')
            ->toArray();
    }
}
