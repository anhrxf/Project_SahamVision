<?php

namespace Tests\Feature;

use App\Models\Stock;
use Tests\TestCase;

class GoldConsolidationTest extends TestCase
{
    /**
     * T0.4: Search XAUUSD returns exactly one active entity.
     */
    public function test_xauusd_search_returns_exactly_one_entity(): void
    {
        $response = $this->getJson('/api/v1/search?q=XAUUSD');
        $response->assertStatus(200);

        $results = $response->json('data') ?? [];
        $this->assertIsArray($results);

        $xauMatches = array_filter($results, fn ($item) => in_array($item['symbol'], ['XAUUSD', 'XAU-USD']));
        $this->assertCount(1, $xauMatches);

        $gold = reset($xauMatches);
        $this->assertEquals('XAUUSD', $gold['symbol']);
        $this->assertEquals('commodity', $gold['category']);

        $stock = Stock::where('symbol', 'XAUUSD')->firstOrFail();
        $this->assertEquals('USD', $stock->currency);
        $this->assertContains((float) $stock->pip_size, [0.01, 0.1]);
        $this->assertContains($stock->provider_symbol, ['XAU/USD', 'GC=F']);
    }

    /**
     * T0.4: Candles endpoint for XAUUSD returns real historical candles.
     */
    public function test_xauusd_candles_endpoint_returns_real_candles(): void
    {
        $response = $this->getJson('/api/v1/candles/XAUUSD');
        $response->assertStatus(200);

        $candles = $response->json('candles');
        $this->assertIsArray($candles);
        $this->assertGreaterThan(100, count($candles));

        // Validate structure of candle bars
        $first = $candles[0];
        $this->assertArrayHasKey('time', $first);
        $this->assertArrayHasKey('open', $first);
        $this->assertArrayHasKey('high', $first);
        $this->assertArrayHasKey('low', $first);
        $this->assertArrayHasKey('close', $first);
        $this->assertGreaterThan(1000, $first['close']);
    }

    /**
     * T0.4: Forex show page for XAUUSD renders Gold Futures disclaimer and real candles.
     */
    public function test_forex_show_page_renders_cleanly_for_xauusd(): void
    {
        $response = $this->get('/forex/XAUUSD');
        $response->assertStatus(200);

        // Required disclaimers and UI checks
        $response->assertSee('Gold Futures (GC=F), bukan spot');
        $response->assertSee('forexCandlestickChart');
        $response->assertDontSee('Simulasi');
    }
}
