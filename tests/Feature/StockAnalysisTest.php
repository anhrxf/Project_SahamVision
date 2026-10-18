<?php

namespace Tests\Feature;

use App\Models\Stock;
use Tests\TestCase;

class StockAnalysisTest extends TestCase
{
    public function test_dashboard_page_loads_successfully(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('SahamVision');
        $response->assertSee('Watchlist');
        $response->assertSee('IHSG');
    }

    public function test_stock_analysis_page_loads(): void
    {
        $stock = Stock::first();
        $this->assertNotNull($stock);

        $response = $this->get('/stocks/'.$stock->clean_symbol);
        $response->assertStatus(200);
        $response->assertSee($stock->clean_symbol);
        $response->assertSee('Orderbook');
    }

    public function test_signals_page_loads(): void
    {
        $response = $this->get('/signals');
        $response->assertStatus(200);
        $response->assertSee('Pusat Sinyal');
    }

    public function test_screener_page_loads(): void
    {
        $response = $this->get('/screener');
        $response->assertStatus(200);
        $response->assertSee('Screener');
    }

    public function test_paper_trading_page_loads(): void
    {
        $response = $this->get('/paper-trading');
        $response->assertStatus(200);
        $response->assertSee('Paper Trading');
    }

    public function test_backtest_page_loads(): void
    {
        $response = $this->get('/backtest');
        $response->assertStatus(200);
        $response->assertSee('Backtester');
    }

    public function test_api_overview_returns_valid_json(): void
    {
        $response = $this->getJson('/api/v1/overview');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'data' => [
                'top_signals',
                'top_gainers',
                'top_losers',
                'system_winrate',
                'timestamp',
            ],
        ]);
    }

    public function test_api_live_quotes_returns_valid_json(): void
    {
        $response = $this->getJson('/api/v1/live-quotes');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'timestamp',
            'data',
        ]);
    }
}
