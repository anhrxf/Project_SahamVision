<?php

namespace App\Console\Commands;

use App\Models\Stock;
use Illuminate\Console\Command;

class ImportIdxStocks extends Command
{
    protected $signature = 'stocks:import-idx {file=data/daftar-saham-bei.csv}';

    protected $description = 'Import master daftar saham BEI dari CSV resmi idx.co.id';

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
        $header = array_map(fn ($h) => mb_strtolower(trim(preg_replace('/[\x{FEFF}\x{200B}]/u', '', $h))), $rawHeader);

        // Peta nama kolom ke index
        $colMap = [];
        $candidates = [
            'kode' => ['kode', 'code', 'ticker', 'symbol', 'kode saham'],
            'nama' => ['nama perusahaan', 'nama', 'name', 'company name', 'emiten'],
            'papan' => ['papan pencatatan', 'papan', 'board', 'listing board', 'listingboard'],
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
            $this->line('Header terdeteksi: '.implode(', ', $rawHeader));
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
            $header = array_map(fn ($h) => mb_strtolower(trim(preg_replace('/[\x{FEFF}\x{200B}]/u', '', $h))), $rawHeader);
            foreach ($candidates as $key => $options) {
                foreach ($options as $opt) {
                    $idx = array_search($opt, $header);
                    if ($idx !== false) {
                        $colMap[$key] = $idx;
                        break;
                    }
                }
            }
            $delimiter = ';';
        } else {
            $delimiter = ',';
        }

        $imported = 0;
        $skipped = 0;
        $top30 = Stock::where('is_active', true)->orderBy('accuracy_rating', 'desc')->pluck('symbol')->take(30)->toArray();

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

            $symbol = $kode.'.JK';
            $papan = isset($colMap['papan']) ? trim($row[$colMap['papan']] ?? '') : null;
            $tanggal = isset($colMap['tanggal']) ? trim($row[$colMap['tanggal']] ?? '') : null;

            // Normalisasi tanggal listing
            $listingDate = null;
            if ($tanggal) {
                // Potong komponen waktu jika ada (e.g. 1997-12-09T00:00:00)
                $tanggalClean = substr($tanggal, 0, 10);
                foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd M Y'] as $fmt) {
                    $dt = \DateTime::createFromFormat($fmt, $tanggalClean);
                    if ($dt) {
                        $listingDate = $dt->format('Y-m-d');
                        break;
                    }
                }
            }

            // Jangan buat harga palsu/simulasi saat impor master emiten
            $existing = Stock::where('symbol', $symbol)->first();

            $updateData = [
                'name' => $nama,
                'category' => 'idx',
                'sector' => ($existing && $existing->sector && $existing->sector !== 'Lainnya') ? $existing->sector : 'Lainnya',
                'is_active' => true,
                'board' => $papan ?: ($existing->board ?? null),
                'listing_date' => $listingDate ?: ($existing->listing_date ?? null),
            ];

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
        $this->line('Total saham aktif IDX: '.Stock::where('is_active', true)->where('category', 'idx')->count());

        return Command::SUCCESS;
    }
}
