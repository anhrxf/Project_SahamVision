<?php

namespace App\Services;

use App\Models\Stock;

class SeedOrderBookProvider implements OrderBookProvider
{
    /**
     * Generate seed-based order book depth.
     */
    public function getOrderBook(Stock $stock): array
    {
        $levels       = (int) config('market.orderbook_levels', 10);
        $last         = (int) $stock->current_price;
        $frac         = $this->beiFraction($last);
        $isArb        = abs($stock->change_percent) >= 14.9;
        $isMarketOpen = (bool) config('market.market_open', false);

        // Seed deterministik jika pasar tutup, atau berbasis jam jika buka
        $seedString = $isMarketOpen
            ? $stock->symbol . date('Y-m-d H:i')
            : $stock->symbol . '2026-10-16';
        mt_srand(crc32($seedString));

        $bids        = [];
        $offers      = [];
        $totalBidLot = 0;
        $totalOffLot = 0;

        $bestBid   = $last;
        $bestOffer = $last + $frac;

        for ($i = 0; $i < $levels; $i++) {
            $bidPrice   = $bestBid   - ($i * $frac);
            $offerPrice = $bestOffer + ($i * $frac);

            $bidPrice   = max(50, (int) round($bidPrice  / $frac) * $frac);
            $offerPrice =          (int) round($offerPrice / $frac) * $frac;

            if ($isArb) {
                $bidLot   = mt_rand(100, 3000);
                $offerLot = mt_rand(80000, 200000);
            } else {
                $bidLot   = mt_rand(8000, 80000);
                $offerLot = mt_rand(8000, 80000);
            }

            $totalBidLot += $bidLot;
            $totalOffLot += $offerLot;

            $bids[]   = ['price' => $bidPrice,   'lot' => $bidLot,   'queue' => mt_rand(5, 80)];
            $offers[] = ['price' => $offerPrice, 'lot' => $offerLot, 'queue' => mt_rand(5, 80)];
        }

        $maxLot = max(
            max(array_column($bids, 'lot')),
            max(array_column($offers, 'lot'))
        );

        foreach ($bids   as &$b) { $b['percent'] = $maxLot > 0 ? round(($b['lot'] / $maxLot) * 100, 1) : 0; }
        foreach ($offers as &$o) { $o['percent'] = $maxLot > 0 ? round(($o['lot'] / $maxLot) * 100, 1) : 0; }

        $grand  = $totalBidLot + $totalOffLot;
        $bidPct = $grand > 0 ? round(($totalBidLot / $grand) * 100, 1) : 50;

        $source = $stock->data_source ?? 'simulated';
        $badgeLabel = match ($source) {
            'verified', 'live' => 'Live',
            'delayed'          => 'Tertunda',
            default            => 'Simulasi',
        };

        $status = ! $isMarketOpen
            ? 'Pasar tutup'
            : ($isArb
                ? 'Auto Rejection Bawah (ARB -15%)'
                : ($bidPct > 52 ? 'Tekanan Beli' : ($bidPct < 48 ? 'Tekanan Jual' : 'Seimbang')));

        return [
            'last_price'             => $last,
            'fraction'               => $frac,
            'levels'                 => $levels,
            'bids'                   => $bids,
            'offers'                 => $offers,
            'total_bid_lot'          => $totalBidLot,
            'total_offer_lot'        => $totalOffLot,
            'bid_pressure_percent'   => $bidPct,
            'offer_pressure_percent' => 100 - $bidPct,
            'is_arb'                 => $isArb,
            'data_source'            => $source,
            'badge_label'            => $badgeLabel,
            'market_open'            => $isMarketOpen,
            'updated_at'             => now()->format('H:i:s'),
            'status'                 => $status,
        ];
    }

    private function beiFraction(int $price): int
    {
        if ($price < 200)   return 1;
        if ($price < 500)   return 2;
        if ($price < 2000)  return 5;
        if ($price < 5000)  return 10;
        return 25;
    }
}
