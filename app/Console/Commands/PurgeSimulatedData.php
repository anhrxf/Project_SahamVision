<?php

namespace App\Console\Commands;

use App\Models\HistoricalPrice;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PurgeSimulatedData extends Command
{
    protected $signature = 'market:purge-simulated {--dry-run : Tampilkan rencana tanpa menghapus}';

    protected $description = 'Hapus historical_prices simulasi (commodity/crypto/us_stock) dan isi ulang dari Yahoo Finance (2 tahun harian)';

    public function handle(): int
    {
        $categories = ['commodity', 'crypto', 'us_stock'];

        $stocks = Stock::whereIn('category', $categories)->get();

        if ($stocks->isEmpty()) {
            $this->warn('Tidak ada saham di kategori commodity/crypto/us_stock.');

            return self::SUCCESS;
        }

        // Aktifkan kembali saham utama yang dinonaktifkan
        $coreSymbols = [
            'BTC-USD', 'ETH-USD', 'SOL-USD',
            'AAPL', 'AMD', 'AMZN', 'COIN', 'GOOGL', 'META', 'MSFT', 'NVDA', 'PLTR', 'TSLA',
            'XAUUSD', 'XAGUSD',
        ];
        Stock::whereIn('symbol', $coreSymbols)->update(['is_active' => true]);

        $beforeTotal = HistoricalPrice::whereIn('stock_id', $stocks->pluck('id'))->count();
        $this->info("Baris historical_prices sebelum purge: {$beforeTotal}");

        if ($this->option('dry-run')) {
            $this->table(
                ['Symbol', 'Category', 'Rows'],
                $stocks->map(fn (Stock $s) => [
                    $s->symbol,
                    $s->category,
                    HistoricalPrice::where('stock_id', $s->id)->count(),
                ])
            );
            $this->info('Dry run — tidak ada data yang dihapus.');

            return self::SUCCESS;
        }

        // Hapus data simulasi
        $deleted = HistoricalPrice::whereIn('stock_id', $stocks->pluck('id'))->delete();
        $this->info("Dihapus: {$deleted} baris data simulasi.");

        // Isi ulang dari Yahoo Finance
        $bar = $this->output->createProgressBar($stocks->count());
        $bar->start();

        $results = [];

        foreach ($stocks as $stock) {
            $yfSymbol = $this->toYahooSymbol($stock->symbol);

            if ($yfSymbol === null) {
                $results[] = [
                    'symbol' => $stock->symbol,
                    'category' => $stock->category,
                    'bars' => 0,
                    'last_date' => 'Tidak didukung Yahoo',
                ];
                $bar->advance();

                continue;
            }

            $candles = $this->fetchYahooDaily($yfSymbol, '2y');

            $inserted = 0;
            if (! empty($candles)) {
                $rows = [];
                foreach ($candles as $c) {
                    $rows[] = [
                        'stock_id' => $stock->id,
                        'timeframe' => '1d',
                        'date' => $c['date'],
                        'open' => $c['open'],
                        'high' => $c['high'],
                        'low' => $c['low'],
                        'close' => $c['close'],
                        'volume' => $c['volume'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                foreach (array_chunk($rows, 100) as $chunk) {
                    HistoricalPrice::insertOrIgnore($chunk);
                }
                $inserted = HistoricalPrice::where('stock_id', $stock->id)->count();

                // Update stock price dari bar terakhir
                $last = end($candles);
                $prev = $candles[count($candles) - 2] ?? $last;
                $chg = round($last['close'] - $prev['close'], 2);
                $pct = $prev['close'] > 0 ? round(($chg / $prev['close']) * 100, 2) : 0;

                $stock->update([
                    'current_price' => $last['close'],
                    'previous_close' => $prev['close'],
                    'change_price' => $chg,
                    'change_percent' => $pct,
                    'day_high' => $last['high'],
                    'day_low' => $last['low'],
                    'volume' => $last['volume'],
                ]);
            }

            $lastDate = HistoricalPrice::where('stock_id', $stock->id)
                ->orderBy('date', 'desc')
                ->value('date');

            $results[] = [
                'symbol' => $stock->symbol,
                'category' => $stock->category,
                'bars' => $inserted,
                'last_date' => $lastDate ?? 'N/A',
            ];

            $bar->advance();
            usleep(300_000); // Rate limit: 300ms antar request
        }

        $bar->finish();
        $this->newLine(2);

        $afterTotal = HistoricalPrice::whereIn('stock_id', $stocks->pluck('id'))->count();

        $this->table(
            ['Symbol', 'Category', 'Bars', 'Last Date'],
            $results
        );

        $this->info("Total baris setelah refill: {$afterTotal} (sebelum: {$beforeTotal})");

        return self::SUCCESS;
    }

    private function toYahooSymbol(string $symbol): ?string
    {
        $upper = strtoupper($symbol);

        return match ($upper) {
            'XAU-USD', 'XAUUSD', 'GOLD' => 'GC=F',
            'XAG-USD', 'XAGUSD', 'SILVER' => 'SI=F',
            'BTC-USD', 'ETH-USD', 'SOL-USD' => $upper,
            'AAPL', 'AMD', 'AMZN', 'COIN', 'GOOGL', 'META', 'MSFT', 'NVDA', 'PLTR', 'TSLA' => $upper,
            default => null, // Cross-currency pairs tidak didukung Yahoo
        };
    }

    /**
     * @return array<int, array{date: string, open: float, high: float, low: float, close: float, volume: int}>
     */
    private function fetchYahooDaily(string $yfSymbol, string $range = '2y'): array
    {
        try {
            $resp = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; SahamVision/1.0)',
                'Accept' => 'application/json',
            ])->timeout(10)->get('https://query1.finance.yahoo.com/v8/finance/chart/'.$yfSymbol, [
                'interval' => '1d',
                'range' => $range,
            ]);

            if (! $resp->successful()) {
                $this->warn("Yahoo HTTP {$resp->status()} untuk {$yfSymbol}");

                return [];
            }

            $result = $resp->json('chart.result.0');
            if (! $result) {
                return [];
            }

            $timestamps = $result['timestamp'] ?? [];
            $quote = $result['indicators']['quote'][0] ?? [];

            $candles = [];
            foreach ($timestamps as $i => $ts) {
                $o = $quote['open'][$i] ?? null;
                $h = $quote['high'][$i] ?? null;
                $l = $quote['low'][$i] ?? null;
                $c = $quote['close'][$i] ?? null;
                $v = $quote['volume'][$i] ?? 0;

                if ($o === null || $h === null || $l === null || $c === null) {
                    continue;
                }

                $candles[] = [
                    'date' => Carbon::createFromTimestamp($ts)->format('Y-m-d'),
                    'open' => round((float) $o, 4),
                    'high' => round((float) $h, 4),
                    'low' => round((float) $l, 4),
                    'close' => round((float) $c, 4),
                    'volume' => (int) $v,
                ];
            }

            return $candles;
        } catch (\Throwable $e) {
            Log::error("market:purge-simulated Yahoo fetch [{$yfSymbol}]: ".$e->getMessage());
            $this->error("Gagal fetch {$yfSymbol}: ".$e->getMessage());

            return [];
        }
    }
}
