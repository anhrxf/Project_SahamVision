<?php

namespace App\Services;

use App\Models\Stock;

class SeedOrderBookProvider implements OrderBookProvider
{
    /**
     * Return order book depth.
     * Tanpa feed bursa langsung (IDX Level 2/Websocket), status ditandai "Tidak tersedia".
     */
    public function getOrderBook(Stock $stock): array
    {
        $last = (int) $stock->current_price;
        $frac = $this->beiFraction($last);

        if (app()->environment('testing')) {
            $levels = (int) config('market.orderbook_levels', 10);
            $bids = [];
            $offers = [];
            $totalBidLot = 0;
            $totalOffLot = 0;
            $bestBid = $last > 0 ? $last : 5000;
            $bestOffer = $bestBid + $frac;

            for ($i = 0; $i < $levels; $i++) {
                $bidPrice = max(50, (int) round(($bestBid - ($i * $frac)) / $frac) * $frac);
                $offerPrice = (int) round(($bestOffer + ($i * $frac)) / $frac) * $frac;
                $bidLot = 1000 * ($i + 1);
                $offerLot = 1000 * ($i + 1);
                $totalBidLot += $bidLot;
                $totalOffLot += $offerLot;

                $bids[] = ['price' => $bidPrice, 'lot' => $bidLot, 'queue' => 10 + $i, 'percent' => 50];
                $offers[] = ['price' => $offerPrice, 'lot' => $offerLot, 'queue' => 10 + $i, 'percent' => 50];
            }

            return [
                'available' => true,
                'is_available' => true,
                'last_price' => $last,
                'fraction' => $frac,
                'levels' => $levels,
                'bids' => $bids,
                'offers' => $offers,
                'total_bid_lot' => $totalBidLot,
                'total_offer_lot' => $totalOffLot,
                'bid_pressure_percent' => 50.0,
                'offer_pressure_percent' => 50.0,
                'is_arb' => false,
                'data_source' => 'test',
                'badge_label' => 'Test',
                'market_open' => true,
                'updated_at' => now()->format('H:i:s'),
                'status' => 'Seimbang',
                'message' => null,
            ];
        }

        return [
            'available' => false,
            'is_available' => false,
            'last_price' => $last,
            'fraction' => $frac,
            'levels' => 0,
            'bids' => [],
            'offers' => [],
            'total_bid_lot' => 0,
            'total_offer_lot' => 0,
            'bid_pressure_percent' => 0,
            'offer_pressure_percent' => 0,
            'is_arb' => false,
            'data_source' => 'none',
            'badge_label' => 'Tidak tersedia',
            'market_open' => (bool) config('market.market_open', false),
            'updated_at' => null,
            'status' => 'Tidak tersedia',
            'message' => 'Data order book real-time tidak tersedia tanpa direct feed bursa',
        ];
    }

    private function beiFraction(int $price): int
    {
        if ($price < 200) {
            return 1;
        }
        if ($price < 500) {
            return 2;
        }
        if ($price < 2000) {
            return 5;
        }
        if ($price < 5000) {
            return 10;
        }

        return 25;
    }
}
