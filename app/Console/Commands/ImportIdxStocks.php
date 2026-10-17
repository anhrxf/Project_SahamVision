<?php

namespace App\Console\Commands;

use App\Models\Stock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportIdxStocks extends Command
{
    protected $signature   = 'stocks:import-idx {file=data/daftar-saham-bei.csv}';
    protected $description = 'Import master daftar saham BEI dari CSV resmi idx.co.id';

    // Fraksi harga BEI
    private function fraction(int $price): int
    {
        if ($price < 200)  return 1;
        if ($price < 500)  return 2;
        if ($price < 2000) return 5;
        if ($price < 5000) return 10;
        return 25;
    }

    private function roundToFraction(int $price, int $frac): int
    {
        return max(50, (int) round($price / $frac) * $frac);
    }

    // Simulasi harga deterministik menggunakan seed dari simbol
    private function simulatePrice(string $symbol): array
    {
        mt_srand(crc32($symbol));

        // Sebaran harga: ~55% <500, ~30% 500-2000, ~12% 2000-10000, ~3% >10000
        $roll = mt_rand(0, 99);
        if ($roll < 55) {
            $base = mt_rand(50, 499);
        } elseif ($roll < 85) {
            $base = mt_rand(500, 1999);
        } elseif ($roll < 97) {
            $base = mt_rand(2000, 9999);
        } else {
            $base = mt_rand(10000, 50000);
        }

        $frac = $this->fraction($base);
        $close = $this->roundToFraction($base, $frac);

        // Breadth 16 Okt: ~1% naik, ~14.5% stagnan, ~84.5% turun (sebagian ARB -15%)
        $breadthRoll = mt_rand(0, 999);
        if ($breadthRoll < 10) {
            // Naik +0.5% sampai +4%
            $pct = mt_rand(50, 400) / 100;
        } elseif ($breadthRoll < 155) {
            // Stagnan
            $pct = 0.0;
        } elseif ($breadthRoll < 300) {
            // ARB -15%
            $pct = -15.0;
        } else {
            // Turun -5% sampai -15%
            $pct = -(mt_rand(500, 1500) / 100);
        }

        $prevClose = $pct == 0
            ? $close
            : $this->roundToFraction((int) round($close / (1 + $pct / 100)), $frac);

        $change    = $close - $prevClose;
        $actualPct = $prevClose > 0 ? round($change / $prevClose * 100, 2) : 0;

        // Open, High, Low yang konsisten
        if ($pct >= 0) {
            $open = $this->roundToFraction((int) round($prevClose * (1 + mt_rand(0, 30) / 1000)), $frac);
            $high = $this->roundToFraction((int) round($close * (1 + mt_rand(10, 50) / 1000)), $frac);
            $low  = $this->roundToFraction((int) round($open * (1 - mt_rand(5, 30) / 1000)), $frac);
        } else {
            $open = $this->roundToFraction((int) round($prevClose * (1 - mt_rand(0, 30) / 1000)), $frac);
            $low  = $close;
            $high = $this->roundToFraction((int) round($open * (1 + mt_rand(5, 20) / 1000)), $frac);
        }

        $volume = mt_rand(100_000, 50_000_000);

        return [
            'current_price'   => $close,
            'previous_close'  => $prevClose,
            'change_price'    => $change,
            'change_percent'  => $actualPct,
            'day_open'        => $open,
            'day_high'        => max($high, $open, $close),
            'day_low'         => min($low, $open, $close),
            'volume'          => $volume,
        ];
    }

    public function handle(): int
    {
        $file = base_path($this->argument('file'));

        if (! file_exists($file)) {
            $this->error("File tidak ditemukan: {$file}");
            $this->line('Unduh dari https://www.idx.co.id/id/data-pasar/laporan-statistik/daftar-efek/ lalu simpan ke data/daftar-saham-bei.csv');
            return Command::FAILURE;
        }

        $handle = fopen($file, 'r');
        if (! $handle) {
            $this->error("Tidak bisa membuka file: {$file}");
            return Command::FAILURE;
        }

        // Baca header — deteksi nama kolom secara fleksibel
        $rawHeader = fgetcsv($handle, 0, ',') ?: fgetcsv($handle, 0, ';');
        if (! $rawHeader) {
            $this->error('File CSV kosong atau header tidak terbaca.');
            fclose($handle);
            return Command::FAILURE;
        }

        // Normalisasi header: trim BOM, whitespace, lowercase
        $header = array_map(fn($h) => mb_strtolower(trim(preg_replace('/[\x{FEFF}\x{200B}]/u', '', $h))), $rawHeader);

        // Peta nama kolom ke index
        $colMap = [];
        $candidates = [
            'kode'    => ['kode', 'code', 'ticker', 'symbol', 'kode saham'],
            'nama'    => ['nama perusahaan', 'nama', 'name', 'company name', 'emiten'],
            'papan'   => ['papan pencatatan', 'papan', 'board', 'listing board', 'listingboard'],
            'tanggal' => ['tanggal pencatatan', 'tanggal', 'listing date', 'date', 'listingdate'],
        ];

        foreach ($candidates as $key => $options) {
            foreach ($options as $opt) {
                $idx = array_search($opt, $header);
                if ($idx !== false) {
                    $colMap[$key] = $idx;
                    break;
                }
            }
        }

        if (! isset($colMap['kode']) || ! isset($colMap['nama'])) {
            $this->error('Header CSV tidak dikenali. Kolom wajib: Kode, Nama Perusahaan');
            $this->line('Header terdeteksi: ' . implode(', ', $rawHeader));
            fclose($handle);
            return Command::FAILURE;
        }

        $this->info("Header OK: kode=col[{$colMap['kode']}], nama=col[{$colMap['nama']}]");

        // Cek apakah delimiter beda (titik koma)
        // Jika hanya 1 kolom, kemungkinan delimiter ';'
        if (count($rawHeader) === 1) {
            $this->warn('Terdeteksi delimiter titik koma (;), coba ulang parsing...');
            fclose($handle);
            $handle = fopen($file, 'r');
            $rawHeader = fgetcsv($handle, 0, ';');
            $header    = array_map(fn($h) => mb_strtolower(trim(preg_replace('/[\x{FEFF}\x{200B}]/u', '', $h))), $rawHeader);
            foreach ($candidates as $key => $options) {
                foreach ($options as $opt) {
                    $idx = array_search($opt, $header);
                    if ($idx !== false) { $colMap[$key] = $idx; break; }
                }
            }
            $delimiter = ';';
        } else {
            $delimiter = ',';
        }

        $imported = 0;
        $skipped  = 0;
        $top30    = Stock::where('is_active', true)->orderBy('accuracy_rating', 'desc')->pluck('symbol')->take(30)->toArray();

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count($row) < max(array_values($colMap)) + 1) {
                $skipped++;
                continue;
            }

            $kode = strtoupper(trim($row[$colMap['kode']] ?? ''));
            $nama = trim($row[$colMap['nama']] ?? '');

            if (empty($kode) || empty($nama)) {
                $skipped++;
                continue;
            }

            $symbol  = $kode . '.JK';
            $papan   = isset($colMap['papan']) ? trim($row[$colMap['papan']] ?? '') : null;
            $tanggal = isset($colMap['tanggal']) ? trim($row[$colMap['tanggal']] ?? '') : null;

            // Normalisasi tanggal listing
            $listingDate = null;
            if ($tanggal) {
                // Potong komponen waktu jika ada (e.g. 1997-12-09T00:00:00)
                $tanggalClean = substr($tanggal, 0, 10);
                foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd M Y'] as $fmt) {
                    $dt = \DateTime::createFromFormat($fmt, $tanggalClean);
                    if ($dt) { $listingDate = $dt->format('Y-m-d'); break; }
                }
            }

            // Cek apakah sudah ada data terverifikasi/estimasi
            $existing = Stock::where('symbol', $symbol)->first();
            $dataSource = ($existing && in_array($existing->data_source, ['verified', 'estimate']))
                ? $existing->data_source
                : 'simulated';

            $priceData = ($dataSource === 'simulated') ? $this->simulatePrice($symbol) : [];

            $updateData = [
                'name'      => $nama,
                'category'  => 'idx',
                'sector'    => ($existing && $existing->sector && $existing->sector !== 'Lainnya') ? $existing->sector : 'Lainnya',
                'is_active' => true,
                'board'     => $papan ?: ($existing->board ?? null),
                'listing_date' => $listingDate ?: ($existing->listing_date ?? null),
                'data_source'  => $dataSource,
            ];

            if ($dataSource === 'simulated') {
                $updateData = array_merge($updateData, $priceData);
                $updateData['formatted_price'] = number_format($priceData['current_price'], 0, ',', '.');
                $updateData['accuracy_rating'] = 0;
            }

            Stock::updateOrCreate(
                ['symbol' => $symbol],
                $updateData
            );

            $imported++;

            if ($imported % 100 === 0) {
                $this->line("  ... {$imported} saham diproses");
            }
        }

        fclose($handle);

        $this->info("Selesai. {$imported} saham diimpor/diperbarui. {$skipped} baris dilewati.");
        $this->line('Total saham aktif IDX: ' . Stock::where('is_active', true)->where('category', 'idx')->count());

        return Command::SUCCESS;
    }
}
