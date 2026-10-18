<?php

namespace App\Console\Commands;

use App\Models\Stock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportDatasetCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'idx:import-dataset
                            {--path=database/dataset/Dataset-Saham-IDX-master : Path ke folder dataset terekstrak}
                            {--symbols=* : Filter simbol saham tertentu (pisahkan koma atau ulangi opsi)}
                            {--limit= : Batasi jumlah emiten yang diimpor}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Impor dataset historis CSV BEI lokal (streaming fgetcsv, chunk 1000 upsert)';

    public function handle(): int
    {
        $basePath = base_path($this->option('path'));
        if (! File::isDirectory($basePath)) {
            $this->error("Direktori dataset tidak ditemukan di: {$basePath}");

            return Command::FAILURE;
        }

        $this->info("Memulai impor dataset dari: {$basePath}");

        // 1. Sinkronisasi Sektor dan Master Emiten
        $this->syncMasterEmiten($basePath);

        // 2. Impor Data Historis Saham
        $this->importHistoricalCandles($basePath);

        $this->newLine();
        $this->info('Impor dataset IDX selesai dengan sukses.');

        return Command::SUCCESS;
    }

    /**
     * Sinkronisasi master emiten dari List Emiten/all.csv dan List Emiten/Sectors/*.csv.
     */
    protected function syncMasterEmiten(string $basePath): void
    {
        $allCsv = $basePath.DIRECTORY_SEPARATOR.'List Emiten'.DIRECTORY_SEPARATOR.'all.csv';
        $sectorsDir = $basePath.DIRECTORY_SEPARATOR.'List Emiten'.DIRECTORY_SEPARATOR.'Sectors';

        if (! File::exists($allCsv)) {
            $this->warn("File {$allCsv} tidak ditemukan, melewati sinkronisasi master emiten.");

            return;
        }

        $this->info('Menyinkronkan master emiten dan sektor...');

        // Petakan simbol ke sektor dari file Sectors/*.csv
        $symbolSectorMap = [];
        if (File::isDirectory($sectorsDir)) {
            foreach (File::files($sectorsDir) as $sectorFile) {
                $sectorName = $sectorFile->getFilenameWithoutExtension();
                if (($h = fopen($sectorFile->getRealPath(), 'r')) !== false) {
                    $header = fgetcsv($h);
                    $codeIdx = 0;
                    if ($header) {
                        foreach ($header as $i => $col) {
                            if (strtolower(trim($col)) === 'code') {
                                $codeIdx = $i;
                                break;
                            }
                        }
                    }
                    while (($row = fgetcsv($h)) !== false) {
                        $code = trim($row[$codeIdx] ?? '');
                        if (! empty($code)) {
                            $symbolSectorMap[strtoupper($code)] = $sectorName;
                        }
                    }
                    fclose($h);
                }
            }
        }

        // Baca all.csv
        $handle = fopen($allCsv, 'r');
        if (! $handle) {
            return;
        }

        $header = fgetcsv($handle);
        $colMap = [];
        foreach ($header as $i => $col) {
            $colMap[strtolower(trim($col))] = $i;
        }

        $codeIdx = $colMap['code'] ?? 0;
        $nameIdx = $colMap['name'] ?? 1;
        $dateIdx = $colMap['listingdate'] ?? 2;
        $boardIdx = $colMap['listingboard'] ?? 4;

        $count = 0;
        $now = now();

        while (($row = fgetcsv($handle)) !== false) {
            $code = strtoupper(trim($row[$codeIdx] ?? ''));
            if (empty($code)) {
                continue;
            }

            $name = trim($row[$nameIdx] ?? $code);
            $listingDate = ! empty($row[$dateIdx]) ? substr(trim($row[$dateIdx]), 0, 10) : null;
            $board = trim($row[$boardIdx] ?? 'Utama');
            $sector = $symbolSectorMap[$code] ?? 'Lainnya';

            // Simbol internal dapat berakhiran .JK atau tidak
            // Cek apakah stock sudah ada
            $existing = Stock::where('symbol', $code)
                ->orWhere('symbol', $code.'.JK')
                ->first();

            if ($existing) {
                $existing->update([
                    'name' => $name,
                    'sector' => $sector,
                    'board' => $board,
                    'listing_date' => $listingDate,
                    'is_active' => true,
                ]);
            } else {
                Stock::create([
                    'symbol' => $code.'.JK',
                    'name' => $name,
                    'sector' => $sector,
                    'board' => $board,
                    'category' => 'idx',
                    'currency' => 'IDR',
                    'listing_date' => $listingDate,
                    'is_active' => true,
                    'current_price' => 0,
                    'previous_close' => 0,
                    'change_price' => 0,
                    'change_percent' => 0,
                    'day_high' => 0,
                    'day_low' => 0,
                    'volume' => 0,
                    'data_source' => 'dataset',
                ]);
            }
            $count++;
        }

        fclose($handle);
        $this->info("Sinkronisasi master emiten selesai: {$count} emiten terdaftar.");
    }

    /**
     * Impor data lilin harian dari Saham/Semua/*.csv.
     */
    protected function importHistoricalCandles(string $basePath): void
    {
        $sahamDir = $basePath.DIRECTORY_SEPARATOR.'Saham'.DIRECTORY_SEPARATOR.'Semua';
        if (! File::isDirectory($sahamDir)) {
            $sahamDir = $basePath.DIRECTORY_SEPARATOR.'Saham';
        }

        if (! File::isDirectory($sahamDir)) {
            $this->warn("Folder Saham tidak ditemukan di: {$sahamDir}");

            return;
        }

        // Ambil filter simbol jika ada
        $filterSymbols = [];
        foreach ((array) $this->option('symbols') as $raw) {
            foreach (explode(',', $raw) as $s) {
                $trimmed = strtoupper(trim($s));
                if (! empty($trimmed)) {
                    if (str_ends_with($trimmed, '.JK')) {
                        $trimmed = substr($trimmed, 0, -3);
                    }
                    $filterSymbols[] = $trimmed;
                }
            }
        }

        $files = File::files($sahamDir);
        if (! empty($filterSymbols)) {
            $files = array_filter($files, function ($file) use ($filterSymbols) {
                return in_array(strtoupper($file->getFilenameWithoutExtension()), $filterSymbols, true);
            });
        }

        $limit = $this->option('limit');
        if ($limit !== null && is_numeric($limit)) {
            $files = array_slice($files, 0, (int) $limit);
        }

        $totalFiles = count($files);
        $this->info("Memproses {$totalFiles} file CSV saham...");

        $bar = $this->output->createProgressBar($totalFiles);
        $bar->start();

        // Siapkan lookup map stock_id
        $stocks = Stock::all()->keyBy(function ($s) {
            $clean = strtoupper($s->symbol);

            return str_ends_with($clean, '.JK') ? substr($clean, 0, -3) : $clean;
        });

        $now = now();
        $totalRowsImported = 0;

        foreach ($files as $file) {
            $sym = strtoupper($file->getFilenameWithoutExtension());
            $stock = $stocks->get($sym);

            if (! $stock) {
                // Buat entitas stock minimal jika belum ada
                $stock = Stock::create([
                    'symbol' => $sym.'.JK',
                    'name' => $sym,
                    'category' => 'idx',
                    'currency' => 'IDR',
                    'is_active' => true,
                    'current_price' => 0,
                    'previous_close' => 0,
                    'change_price' => 0,
                    'change_percent' => 0,
                    'day_high' => 0,
                    'day_low' => 0,
                    'volume' => 0,
                    'data_source' => 'dataset',
                ]);
                $stocks->put($sym, $stock);
            }

            $stockId = $stock->id;
            $handle = fopen($file->getRealPath(), 'r');
            if (! $handle) {
                $bar->advance();

                continue;
            }

            $header = fgetcsv($handle);
            if (! $header) {
                fclose($handle);
                $bar->advance();

                continue;
            }

            $colMap = [];
            foreach ($header as $i => $col) {
                $colMap[strtolower(trim($col))] = $i;
            }

            $dateIdx = $colMap['date'] ?? null;
            $openIdx = $colMap['open_price'] ?? $colMap['open'] ?? null;
            $highIdx = $colMap['high'] ?? null;
            $lowIdx = $colMap['low'] ?? null;
            $closeIdx = $colMap['close'] ?? null;
            $volIdx = $colMap['volume'] ?? null;

            if ($dateIdx === null || $closeIdx === null) {
                fclose($handle);
                $bar->advance();

                continue;
            }

            $chunk = [];
            $latestPrice = 0;
            $latestDate = null;
            $latestPrev = 0;

            while (($row = fgetcsv($handle)) !== false) {
                $rawDate = trim($row[$dateIdx] ?? '');
                if (empty($rawDate)) {
                    continue;
                }

                $close = (float) ($row[$closeIdx] ?? 0);
                if ($close <= 0) {
                    continue; // Skip baris tanpa harga
                }

                $open = $openIdx !== null ? (float) ($row[$openIdx] ?? $close) : $close;
                $high = $highIdx !== null ? (float) ($row[$highIdx] ?? $close) : $close;
                $low = $lowIdx !== null ? (float) ($row[$lowIdx] ?? $close) : $close;
                $vol = $volIdx !== null ? (int) (float) ($row[$volIdx] ?? 0) : 0;

                // Normalisasi bar candle: pastikan high >= max(open,close) dan low <= min(open,close)
                $high = max($high, $open, $close);
                $low = min($low, $open, $close);

                $formattedDate = substr($rawDate, 0, 10);

                $chunk[] = [
                    'stock_id' => $stockId,
                    'timeframe' => '1d',
                    'date' => $formattedDate,
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'close' => $close,
                    'volume' => $vol,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $latestPrice = $close;
                $latestDate = $formattedDate;

                if (count($chunk) >= 1000) {
                    DB::table('historical_prices')->upsert(
                        $chunk,
                        ['stock_id', 'timeframe', 'date'],
                        ['open', 'high', 'low', 'close', 'volume', 'updated_at']
                    );
                    $totalRowsImported += count($chunk);
                    $chunk = [];
                }
            }

            if (! empty($chunk)) {
                DB::table('historical_prices')->upsert(
                    $chunk,
                    ['stock_id', 'timeframe', 'date'],
                    ['open', 'high', 'low', 'close', 'volume', 'updated_at']
                );
                $totalRowsImported += count($chunk);
            }

            fclose($handle);

            // Perbarui harga terakhir stock dari dataset jika saat ini masih 0
            if ($latestPrice > 0 && ($stock->current_price == 0 || empty($stock->current_price))) {
                $stock->update([
                    'current_price' => $latestPrice,
                    'previous_close' => $latestPrice,
                    'data_source' => 'dataset',
                ]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Total {$totalRowsImported} baris candle historis berhasil di-upsert.");
    }
}
