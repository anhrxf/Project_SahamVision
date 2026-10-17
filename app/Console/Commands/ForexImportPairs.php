<?php

namespace App\Console\Commands;

use App\Models\Stock;
use App\Services\TwelveDataService;
use Illuminate\Console\Command;

class ForexImportPairs extends Command
{
    protected $signature = 'forex:import-pairs {--refresh : Paksa refresh cache data dari Twelve Data}';
    protected $description = 'Import master pasangan forex dan komoditas logam dari Twelve Data API';

    public function handle(TwelveDataService $twelveData): int
    {
        $this->info('Mengambil data forex pairs dan commodities dari Twelve Data...');
        $forceRefresh = (bool) $this->option('refresh');

        $pairs = $twelveData->forexPairs($forceRefresh);
        $commodities = $twelveData->commodities($forceRefresh);

        if (empty($pairs) && empty($commodities)) {
            $this->error('Tidak ada data yang diterima dari Twelve Data API.');
            return 1;
        }

        $imported = 0;
        $groupCounts = [
            'Major'        => 0,
            'Minor'        => 0,
            'Exotic'       => 0,
            'Exotic-Cross' => 0,
            'Metals'       => 0,
        ];

        // 1. Process Forex Pairs
        foreach ($pairs as $item) {
            $providerSymbol = trim($item['symbol'] ?? '');
            if (! str_contains($providerSymbol, '/')) {
                continue;
            }

            $symbol = strtoupper(str_replace('/', '', $providerSymbol));
            if (empty($symbol)) {
                continue;
            }

            $rawGroup = trim($item['currency_group'] ?? '');
            $group = match (strtolower($rawGroup)) {
                'major'        => 'Major',
                'minor'        => 'Minor',
                'exotic'       => 'Exotic',
                'exotic-cross', 'exotic cross' => 'Exotic-Cross',
                default        => (!empty($rawGroup) ? ucfirst($rawGroup) : 'Minor'),
            };

            if (! isset($groupCounts[$group])) {
                $groupCounts[$group] = 0;
            }

            $isJpy = str_contains($providerSymbol, 'JPY');
            $pipSize = $isJpy ? 0.01 : 0.0001;

            $baseName = $item['currency_base'] ?? '';
            $quoteName = $item['currency_quote'] ?? '';
            $name = ($baseName && $quoteName) ? "{$baseName} / {$quoteName}" : "Forex {$providerSymbol}";

            Stock::updateOrCreate(
                ['symbol' => $symbol],
                [
                    'name'            => $name,
                    'category'        => 'forex',
                    'sector'          => 'Forex',
                    'provider_symbol' => $providerSymbol,
                    'currency_group'  => $group,
                    'pip_size'        => $pipSize,
                    'data_source'     => 'delayed',
                    'is_active'       => true,
                ]
            );

            $groupCounts[$group]++;
            $imported++;
        }

        // 2. Process Metals from Commodities (XAU, XAG)
        foreach ($commodities as $item) {
            $providerSymbol = trim($item['symbol'] ?? '');
            if (! str_contains($providerSymbol, '/')) {
                continue;
            }

            $symbol = strtoupper(str_replace('/', '', $providerSymbol));
            if (! str_starts_with($symbol, 'XAU') && ! str_starts_with($symbol, 'XAG')) {
                continue;
            }

            $name = $item['name'] ?? "Commodity {$providerSymbol}";
            $group = 'Metals';
            $pipSize = 0.01;

            Stock::updateOrCreate(
                ['symbol' => $symbol],
                [
                    'name'            => $name,
                    'category'        => 'commodity',
                    'sector'          => 'Metals',
                    'provider_symbol' => $providerSymbol,
                    'currency_group'  => $group,
                    'pip_size'        => $pipSize,
                    'data_source'     => 'delayed',
                    'is_active'       => true,
                ]
            );

            $groupCounts['Metals']++;
            $imported++;
        }

        $this->info("Berhasil mengimpor {$imported} instrumen forex & komoditas.");
        $this->newLine();

        $tableData = [];
        foreach ($groupCounts as $grp => $cnt) {
            if ($cnt > 0) {
                $tableData[] = [$grp, $cnt];
            }
        }
        $this->table(['Grup', 'Jumlah Pair'], $tableData);

        return 0;
    }
}
