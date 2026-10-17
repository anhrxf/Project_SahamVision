<?php

namespace App\Services;

use App\Models\Stock;

class BandarmologiService
{
    /**
     * Analyze broker accumulation/distribution and foreign flow for Indonesian/Global Stocks
     */
    public function analyzeFlow(Stock $stock, array $candles = []): array
    {
        $flow = $stock->foreign_net_flow;
        $price = $stock->current_price;
        $volume = $stock->volume;

        // Determine Bandarmologi status
        if ($flow > 50000000000) { // > 50 Milyar IDR
            $status = 'BIG ACCUMULATION';
            $statusText = 'Akumulasi Masif (Big Whale / Asing)';
            $color = 'emerald';
            $score = 95;
            $desc = 'Dana institusi besar / asing terus melakukan pembelian agresif tanpa menjatuhkan harga.';
        } elseif ($flow > 10000000000) { // 10 - 50 Milyar
            $status = 'ACCUMULATION';
            $statusText = 'Akumulasi Normal';
            $color = 'green';
            $score = 80;
            $desc = 'Terpantau serapan barang secara teratur oleh broker-broker asing/institusi teratas.';
        } elseif ($flow < -50000000000) { // < -50 Milyar
            $status = 'BIG DISTRIBUTION';
            $statusText = 'Distribusi Masif (Big Whale / Asing Keluar)';
            $color = 'rose';
            $score = 15;
            $desc = 'Pemain besar sedang melakukan aksi keluar (profit taking/cut loss) dalam jumlah masif.';
        } elseif ($flow < -10000000000) {
            $status = 'DISTRIBUTION';
            $statusText = 'Distribusi Normal';
            $color = 'red';
            $score = 30;
            $desc = 'Arus keluar dana asing / institusi melebihi serapan ritel.';
        } else {
            $status = 'NEUTRAL';
            $statusText = 'Netral / Konsolidasi';
            $color = 'slate';
            $score = 50;
            $desc = 'Aliran dana seimbang antara akumulasi dan distribusi.';
        }

        // Top 3 Broker Simulation (e.g. YU, CC, ZP, RX, AK, BK)
        $topBrokers = [
            'buyers' => [
                ['code' => 'AK', 'name' => 'UBS Sekuritas', 'lots' => rand(150000, 450000), 'avg_price' => round($price * (1 - (rand(1, 10) / 1000)), 0)],
                ['code' => 'BK', 'name' => 'J.P. Morgan Sekuritas', 'lots' => rand(120000, 380000), 'avg_price' => round($price * (1 - (rand(1, 8) / 1000)), 0)],
                ['code' => 'ZP', 'name' => 'Maybank Sekuritas', 'lots' => rand(90000, 250000), 'avg_price' => round($price, 0)],
            ],
            'sellers' => [
                ['code' => 'PD', 'name' => 'Indo Premier (Ritel)', 'lots' => rand(100000, 280000), 'avg_price' => round($price * (1 + (rand(1, 8) / 1000)), 0)],
                ['code' => 'XC', 'name' => 'Ajaib Sekuritas (Ritel)', 'lots' => rand(90000, 260000), 'avg_price' => round($price * (1 + (rand(2, 10) / 1000)), 0)],
                ['code' => 'YP', 'name' => 'Mirae Asset (Ritel)', 'lots' => rand(80000, 220000), 'avg_price' => round($price, 0)],
            ]
        ];

        // Format foreign net flow to human readable IDR
        $flowFormatted = $this->formatCurrency($flow, $stock->currency);

        return [
            'status' => $status,
            'status_text' => $statusText,
            'color' => $color,
            'score' => $score,
            'description' => $desc,
            'net_flow_raw' => $flow,
            'net_flow_formatted' => $flowFormatted,
            'is_accumulation' => ($flow > 0),
            'top_brokers' => $topBrokers,
        ];
    }

    protected function formatCurrency(float $amount, string $currency): string
    {
        $abs = abs($amount);
        $sign = $amount < 0 ? '-' : '+';

        if ($currency === 'IDR') {
            if ($abs >= 1000000000000) {
                return $sign . 'Rp ' . round($abs / 1000000000000, 2) . ' T (Triliun)';
            } elseif ($abs >= 1000000000) {
                return $sign . 'Rp ' . round($abs / 1000000000, 2) . ' M (Milyar)';
            } elseif ($abs >= 1000000) {
                return $sign . 'Rp ' . round($abs / 1000000, 2) . ' Jt';
            }
            return $sign . 'Rp ' . number_format($abs, 0, ',', '.');
        } else {
            if ($abs >= 1000000000) {
                return $sign . '$' . round($abs / 1000000000, 2) . ' B';
            } elseif ($abs >= 1000000) {
                return $sign . '$' . round($abs / 1000000, 2) . ' M';
            }
            return $sign . '$' . number_format($abs, 2, '.', ',');
        }
    }
}
