<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Services\YahooFinanceService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveMarketTest extends TestCase
{
    /**
     * Test single stock quote endpoint for IDX stock (e.g. BBCA).
     */
    public function test_single_stock_quote_returns_successful_data(): void
    {
        $response = $this->getJson('/api/v1/quote/BBCA');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'symbol',
            'data_source',
            'price',
            'formatted_price',
            'change_price',
            'change_percent',
        ]);
        $this->assertEquals('BBCA', $response->json('symbol'));
    }

    /**
     * Test single stock quote for non-BBCA symbols (BBRI and TLKM).
     */
    public function test_quotes_work_for_multiple_stocks(): void
    {
        foreach (['BBRI', 'TLKM', 'ASII'] as $sym) {
            $response = $this->getJson("/api/v1/quote/{$sym}");
            $response->assertStatus(200);
            $response->assertJson(['status' => 'success', 'symbol' => $sym]);
            $this->assertIsNumeric($response->json('price'));
        }
    }

    /**
     * Test batch quotes endpoint for multiple symbols.
     */
    public function test_batch_quotes_endpoint(): void
    {
        $response = $this->getJson('/api/v1/quotes?symbols=BBCA,BBRI,TLKM');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'timestamp',
            'data' => [
                '*' => [
                    'symbol',
                    'price',
                    'formatted_price',
                    'change_price',
                    'change_percent',
                    'data_source',
                ]
            ]
        ]);

        $symbols = collect($response->json('data'))->pluck('symbol')->toArray();
        $this->assertContains('BBCA', $symbols);
        $this->assertContains('BBRI', $symbols);
        $this->assertContains('TLKM', $symbols);
    }

    /**
     * Test orderbook endpoint for any symbol returns 10 levels of bids and offers.
     */
    public function test_orderbook_endpoint_generates_valid_depth_for_all_stocks(): void
    {
        foreach (['BBCA', 'BBRI', 'BBNI'] as $sym) {
            $response = $this->getJson("/api/v1/orderbook/{$sym}");
            $response->assertStatus(200);
            $response->assertJsonStructure([
                'status',
                'symbol',
                'price',
                'data' => [
                    'bids',
                    'offers',
                    'total_bid_lot',
                    'total_offer_lot',
                    'bid_pressure_percent',
                    'offer_pressure_percent',
                    'status',
                ]
            ]);

            $bids = $response->json('data.bids');
            $offers = $response->json('data.offers');
            $this->assertCount(10, $bids);
            $this->assertCount(10, $offers);
        }
    }

    /**
     * Test candles endpoint for any symbol.
     */
    public function test_candles_endpoint_returns_candle_array(): void
    {
        $response = $this->getJson('/api/v1/candles/BBRI?tf=1D');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'symbol',
            'data' => [
                '*' => [
                    'time',
                    'open',
                    'high',
                    'low',
                    'close',
                    'volume',
                ]
            ]
        ]);
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertNotEmpty($data);
    }

    /**
     * Test running trades endpoint.
     */
    public function test_running_trades_endpoint(): void
    {
        $response = $this->getJson('/api/v1/running-trades');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'data' => [
                '*' => [
                    'time',
                    'symbol',
                    'price',
                    'change_percent',
                    'lot',
                    'action',
                    'color',
                ]
            ]
        ]);
    }
}
