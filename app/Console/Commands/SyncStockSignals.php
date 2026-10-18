<?php

namespace App\Console\Commands;

use App\Services\StockDataService;
use Illuminate\Console\Command;

class SyncStockSignals extends Command
{
    protected $signature = 'stocks:sync-signals';

    protected $aliases = ['stock:sync'];

    protected $description = 'Recalculate technical indicators and synchronize confluence signals';

    public function handle(StockDataService $stockService): int
    {
        $this->info('Starting Confluence Signal calculation and market synchronization...');
        $stockService->syncAllSignals();
        $this->info('All stock signals synchronized successfully!');

        return Command::SUCCESS;
    }
}
