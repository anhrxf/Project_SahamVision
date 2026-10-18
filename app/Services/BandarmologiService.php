<?php

namespace App\Services;

use App\Models\Stock;

class BandarmologiService
{
    public function __construct(
        protected ?GoApiService $goApi = null
    ) {
        $this->goApi = $goApi ?? app(GoApiService::class);
    }

    /**
     * Analyze broker accumulation/distribution and foreign flow for Indonesian/Global Stocks.
     * Tidak menggunakan angka atau broker acak/simulasi.
     */
    public function analyzeFlow(Stock $stock, array $candles = []): array
    {
        $flow = (float) ($stock->foreign_net_flow ?? 0);
        $price = (float) ($stock->current_price ?? 0);
        $volume = (float) ($stock->volume ?? 0);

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

        // Ambil broker summary nyata dari GoAPI jika aktif
        $topBrokers = [
            'available' => false,
            'message' => 'Data broker summary memerlukan GoAPI aktif',
            'buyers' => [],
            'sellers' => [],
        ];

        if ($this->goApi && $this->goApi->isAvailable()) {
            $cleanSymbol = preg_replace('/\.JK$/i', '', strtoupper($stock->symbol));
            $summaryRes = $this->goApi->getBrokerSummary($cleanSymbol);
            if (! empty($summaryRes)) {
                $buyers = [];
                $sellers = [];

                if (isset($summaryRes['top_buyers']) || isset($summaryRes['buyers'])) {
                    $buyers = $summaryRes['top_buyers'] ?? $summaryRes['buyers'] ?? [];
                    $sellers = $summaryRes['top_sellers'] ?? $summaryRes['sellers'] ?? [];
                } elseif (is_array($summaryRes)) {
                    foreach ($summaryRes as $row) {
                        $side = strtoupper($row['side'] ?? '');
                        $brokerItem = [
                            'code' => $row['broker']['code'] ?? $row['code'] ?? '??',
                            'name' => $row['broker']['name'] ?? $row['broker_name'] ?? $row['name'] ?? '',
                            'lots' => (int) ($row['lot'] ?? $row['lots'] ?? 0),
                            'value' => (float) ($row['value'] ?? 0),
                        ];
                        if ($side === 'BUY') {
                            $buyers[] = $brokerItem;
                        } elseif ($side === 'SELL') {
                            $sellers[] = $brokerItem;
                        }
                    }
                }

                $topBrokers = [
                    'available' => true,
                    'message' => 'Live GoAPI Broker Summary',
                    'buyers' => array_slice($buyers, 0, 3),
                    'sellers' => array_slice($sellers, 0, 3),
                ];
            }
        }

        // Format foreign net flow to human readable IDR
        $flowFormatted = $this->formatCurrency($flow, $stock->currency ?? 'IDR');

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
                return $sign.'Rp '.round($abs / 1000000000000, 2).' T (Triliun)';
            } elseif ($abs >= 1000000000) {
                return $sign.'Rp '.round($abs / 1000000000, 2).' M (Milyar)';
            } elseif ($abs >= 1000000) {
                return $sign.'Rp '.round($abs / 1000000, 2).' Jt';
            }

            return $sign.'Rp '.number_format($abs, 0, ',', '.');
        } else {
            if ($abs >= 1000000000) {
                return $sign.'$'.round($abs / 1000000000, 2).' B';
            } elseif ($abs >= 1000000) {
                return $sign.'$'.round($abs / 1000000, 2).' M';
            }

            return $sign.'$'.number_format($abs, 2, '.', ',');
        }
    }
}
