<?php

namespace App\Services;

use App\Models\Stock;

interface OrderBookProvider
{
    /**
     * Get order book depth for a stock.
     *
     * @param Stock $stock
     * @return array
     */
    public function getOrderBook(Stock $stock): array;
}
