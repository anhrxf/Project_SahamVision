<?php

namespace Database\Seeders;

use App\Models\BacktestResult;
use App\Models\PaperTrade;
use App\Models\Signal;
use App\Models\Stock;
use App\Services\BacktestEngine;
use App\Services\StockDataService;
use Illuminate\Database\Seeder;

class StockDataSeeder extends Seeder
{
    public function run(StockDataService $stockService, BacktestEngine $backtestEngine): void
    {
        $this->command->info('Initializing Stock & Asset Universe...');
        $universe = $stockService->getInitialUniverse();

        foreach ($universe as $item) {
            $stock = Stock::updateOrCreate(
                ['symbol' => $item['symbol']],
                [
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'sector' => $item['sector'],
                    'currency' => $item['currency'],
                    'current_price' => $item['base_price'],
                    'previous_close' => $item['base_price'],
                    'foreign_net_flow' => $item['foreign_flow'],
                    'pe_ratio' => $item['pe_ratio'],
                    'pbv_ratio' => $item['pbv_ratio'],
                    'market_cap' => $item['market_cap'],
                    'accuracy_rating' => $item['accuracy'],
                    'is_active' => true,
                ]
            );

            $this->command->info("Generating historical candles & signals for: {$stock->symbol}...");
            $stockService->generateCandlesForStock($stock, $item['base_price'], 180);

            // Generate initial backtest result for top stocks
            if (in_array($stock->symbol, ['BBCA.JK', 'BBRI.JK', 'NVDA', 'BTC-USD'])) {
                $btResult = $backtestEngine->runBacktest($stock, 'CONFLUENCE_PRO', 180);
                BacktestResult::create([
                    'stock_id' => $stock->id,
                    'strategy_name' => 'Confluence Pro (Multi-Factor)',
                    'timeframe' => '1D',
                    'period_days' => 180,
                    'win_rate_percent' => $btResult['win_rate_percent'],
                    'total_trades' => $btResult['total_trades'],
                    'winning_trades' => $btResult['winning_trades'],
                    'losing_trades' => $btResult['losing_trades'],
                    'profit_factor' => $btResult['profit_factor'],
                    'max_drawdown_percent' => $btResult['max_drawdown_percent'],
                    'net_profit_percent' => $btResult['net_profit_percent'],
                    'trade_logs' => $btResult['trades'],
                ]);
            }
        }

        // Seed some sample paper trades
        $bbca = Stock::where('symbol', 'BBCA.JK')->first();
        if ($bbca) {
            $signal = Signal::where('stock_id', $bbca->id)->first();
            PaperTrade::create([
                'stock_id' => $bbca->id,
                'signal_id' => $signal?->id,
                'trade_type' => 'BUY',
                'entry_price' => $bbca->current_price * 0.96,
                'shares_count' => 2500, // 25 lot
                'total_invested' => ($bbca->current_price * 0.96) * 2500,
                'stop_loss' => $bbca->current_price * 0.92,
                'take_profit' => $bbca->current_price * 1.08,
                'status' => 'OPEN',
                'opened_at' => now()->subDays(5),
            ]);
        }

        $nvda = Stock::where('symbol', 'NVDA')->first();
        if ($nvda) {
            PaperTrade::create([
                'stock_id' => $nvda->id,
                'trade_type' => 'BUY',
                'entry_price' => 124.50,
                'shares_count' => 100,
                'total_invested' => 12450.00,
                'stop_loss' => 118.00,
                'take_profit' => 142.00,
                'exit_price' => 138.50,
                'status' => 'CLOSED',
                'realized_pnl' => 1400.00,
                'realized_pnl_percent' => 11.24,
                'close_reason' => 'TAKE_PROFIT',
                'opened_at' => now()->subDays(14),
                'closed_at' => now()->subDays(2),
            ]);
        }

        $this->command->info('Stock data seeding completed successfully!');
    }
}
