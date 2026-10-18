<?php

namespace App\Console\Commands;

use App\Models\HistoricalPrice;
use App\Models\Stock;
use App\Services\YahooFinanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BackfillGapCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'idx:backfill-gap
                            {--symbols=* : Filter simbol tertentu}
                            {--limit=30 : Batas emiten yang di-backfill (default 30 emiten teratas)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Isi celah data historis dari tanggal terakhir di dataset hingga hari ini via Yahoo Finance';

    public function handle(YahooFinanceService $yahoo): int
    {
        $this->info('Memulai backfill celah data historis via Yahoo Finance...');

        $symbolsOption = (array) $this->option('symbols');
        $filterSymbols = [];
        foreach ($symbolsOption as $raw) {
            foreach (explode(',', $raw) as $s) {
                $trimmed = strtoupper(trim($s));
                if (! empty($trimmed)) {
                    $filterSymbols[] = $trimmed;
                    $filterSymbols[] = $trimmed.'.JK';
                }
            }
        }

        $query = Stock::where('is_active', true)->where('category', 'idx');
        if (! empty($filterSymbols)) {
            $query->whereIn('symbol', array_unique($filterSymbols));
        } else {
            $limit = (int) $this->option('limit');
            if ($limit > 0) {
                $query->orderBy('volume', 'desc')->limit($limit);
            }
        }

        $stocks = $query->get();
        if ($stocks->isEmpty()) {
            $this->warn('Tidak ada saham yang cocok untuk backfill.');

            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar($stocks->count());
        $bar->start();

        $today = now('Asia/Jakarta')->format('Y-m-d');
        $totalBarsUpserted = 0;
        $now = now();

        foreach ($stocks as $stock) {
            $cleanSym = strtoupper($stock->symbol);
            if (str_ends_with($cleanSym, '.JK')) {
                $cleanSym = substr($cleanSym, 0, -3);
            }

            // Dapatkan tanggal terakhir di database untuk timeframe 1d
            $lastDate = HistoricalPrice::where('stock_id', $stock->id)
                ->whereIn('timeframe', ['1d', '1D'])
                ->max('date');

            if (! $lastDate) {
                $lastDate = '2025-01-01';
            }

            // Jika tanggal terakhir sudah hari ini atau kemarin sore, lewati
            if ($lastDate >= $today) {
                $bar->advance();

                continue;
            }

            try {
                // Ambil lilin harian dari Yahoo Finance
                $candles = $yahoo->getCandles($cleanSym, '1D');
                if (empty($candles)) {
                    $bar->advance();

                    continue;
                }

                $newBars = [];
                $latestBar = null;

                foreach ($candles as $c) {
                    $barDate = $c['time'];
                    if (! is_string($barDate) || strlen($barDate) < 10) {
                        continue;
                    }
                    $barDate = substr($barDate, 0, 10);

                    if ($barDate > $lastDate) {
                        $open = (float) ($c['open'] ?? 0);
                        $high = (float) ($c['high'] ?? 0);
                        $low = (float) ($c['low'] ?? 0);
                        $close = (float) ($c['close'] ?? 0);
                        $vol = (int) ($c['volume'] ?? 0);

                        if ($close <= 0) {
                            continue;
                        }

                        // Normalisasi lilin
                        $high = max($high, $open, $close);
                        $low = min($low, $open, $close);

                        $newBars[] = [
                            'stock_id' => $stock->id,
                            'timeframe' => '1d',
                            'date' => $barDate,
                            'open' => $open,
                            'high' => $high,
                            'low' => $low,
                            'close' => $close,
                            'volume' => $vol,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        $latestBar = $c;
                    }
                }

                if (! empty($newBars)) {
                    DB::table('historical_prices')->upsert(
                        $newBars,
                        ['stock_id', 'timeframe', 'date'],
                        ['open', 'high', 'low', 'close', 'volume', 'updated_at']
                    );
                    $totalBarsUpserted += count($newBars);

                    if ($latestBar) {
                        $c = (float) $latestBar['close'];
                        $stock->update([
                            'current_price' => $c,
                            'day_high' => (float) $latestBar['high'],
                            'day_low' => (float) $latestBar['low'],
                            'volume' => (int) ($latestBar['volume'] ?? 0),
                            'data_source' => 'yahoo',
                        ]);
                    }
                }

            } catch (\Throwable $e) {
                Log::warning("Backfill error [{$cleanSym}]: ".$e->getMessage());
            }

            usleep(150_000); // 150ms jeda agar ramah API
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Backfill selesai: {$totalBarsUpserted} candle baru ditambahkan.");

        return Command::SUCCESS;
    }
}
