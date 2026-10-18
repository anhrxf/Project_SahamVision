<?php

namespace App\Services;

use App\Models\Stock;

interface OrderBookProvider
{
    /**
     * Get order book depth for a stock.
     */
    public function getOrderBook(Stock $stock): array;
}
