<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\StockDataService;

class SyncStockSignals extends Command
{
    protected $signature = 'stock:sync';
    protected $description = 'Recalculate technical indicators and synchronize high-accuracy confluence signals';

    public function handle(StockDataService $stockService): int
    {
        $this->info('Starting Confluence Signal calculation and market synchronization...');
        $stockService->syncAllSignals();
        $this->info('All stock signals synchronized successfully!');
        return Command::SUCCESS;
    }
}
