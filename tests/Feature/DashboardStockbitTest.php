<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Services\MarketStatusService;
use Carbon\Carbon;
use Tests\TestCase;

class DashboardStockbitTest extends TestCase
{
    /**
     * 1. Dashboard tidak memuat BBCA sebagai simbol grafik default; simbol default grafik adalah IHSG.
     */
    public function test_dashboard_default_chart_symbol_is_ihsg_not_bbca(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $content = $response->getContent();

        // Default chart symbol must be IHSG (^JKSE), not BBCA
        $this->assertStringContainsString("chartSymbol: '^JKSE'", $content);
        $this->assertStringContainsString("chartTitle: 'IHSG'", $content);
        $this->assertStringNotContainsString("chartSymbol: 'BBCA'", $content);
        $this->assertStringNotContainsString("chartSymbol: 'BBCA.JK'", $content);
    }

    /**
     * 2. Market-movers gainers hanya berisi persen positif dan terurut menurun.
     */
    public function test_market_movers_gainers_only_positive_and_descending(): void
    {
        $response = $this->getJson('/api/v1/market-movers?type=gainers&limit=20');
        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertIsArray($data);

        $lastPct = null;
        foreach ($data as $item) {
            $this->assertGreaterThan(0, $item['change_percent'], "Gainer item {$item['symbol']} must have change_percent > 0");

            if ($lastPct !== null) {
                $this->assertLessThanOrEqual($lastPct, $item['change_percent'], 'Gainers must be sorted descending');
            }
            $lastPct = $item['change_percent'];
        }
    }

    /**
     * 3. Market-movers losers hanya negatif dan terurut menaik (paling minus di awal).
     */
    public function test_market_movers_losers_only_negative_and_ascending(): void
    {
        $response = $this->getJson('/api/v1/market-movers?type=losers&limit=20');
        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertIsArray($data);

        $lastPct = null;
        foreach ($data as $item) {
            $this->assertLessThan(0, $item['change_percent'], "Loser item {$item['symbol']} must have change_percent < 0");

            if ($lastPct !== null) {
                $this->assertGreaterThanOrEqual($lastPct, $item['change_percent'], 'Losers must be sorted ascending');
            }
            $lastPct = $item['change_percent'];
        }
    }

    /**
     * 4. Volume dan value mengabaikan volume 0 dan saham nonaktif, dan limit dihormati.
     */
    public function test_market_movers_volume_and_value_ignore_zero_volume_and_inactive_stocks(): void
    {
        // Test Volume
        $volResponse = $this->getJson('/api/v1/market-movers?type=volume&limit=10');
        $volResponse->assertStatus(200);
        $volData = $volResponse->json('data');
        $this->assertLessThanOrEqual(10, count($volData));

        foreach ($volData as $item) {
            $this->assertGreaterThan(0, $item['volume'], 'Volume leader must have volume > 0');
            $stock = Stock::where('symbol', $item['symbol'])->first();
            if ($stock) {
                $this->assertTrue((bool)$stock->is_active, 'Stock must be active');
                $this->assertEquals('idx', $stock->category, 'Stock must belong to idx category');
            }
        }

        // Test Value
        $valResponse = $this->getJson('/api/v1/market-movers?type=value&limit=10');
        $valResponse->assertStatus(200);
        $valData = $valResponse->json('data');
        $this->assertLessThanOrEqual(10, count($valData));

        foreach ($valData as $item) {
            $this->assertGreaterThan(0, $item['volume'], 'Value leader must have volume > 0');
            $this->assertGreaterThan(0, $item['value'], 'Value leader must have value > 0');
            $stock = Stock::where('symbol', $item['symbol'])->first();
            if ($stock) {
                $this->assertTrue((bool)$stock->is_active, 'Stock must be active');
                $this->assertEquals('idx', $stock->category, 'Stock must belong to idx category');
            }
        }
    }

    /**
     * 5. Sparklines menolak lebih dari 50 simbol dan mengembalikan array untuk simbol yang valid.
     */
    public function test_sparklines_rejects_over_50_symbols_and_returns_array_for_valid(): void
    {
        // Rejects > 50 symbols
        $manySymbols = array_map(fn($i) => "STK{$i}.JK", range(1, 51));
        $rejectResponse = $this->getJson('/api/v1/sparklines?symbols=' . implode(',', $manySymbols));
        $rejectResponse->assertStatus(422);

        // Valid symbols return array structure
        $validResponse = $this->getJson('/api/v1/sparklines?symbols=BBCA.JK,BBRI.JK&range=1M');
        $validResponse->assertStatus(200);
        $data = $validResponse->json();

        $this->assertArrayHasKey('BBCA.JK', $data);
        $this->assertArrayHasKey('BBRI.JK', $data);
        $this->assertIsArray($data['BBCA.JK']['points']);
        $this->assertContains($data['BBCA.JK']['direction'], ['up', 'down']);
        $this->assertLessThanOrEqual(22, count($data['BBCA.JK']['points']));
    }

    /**
     * 6. Helper status pasar mengembalikan "Tutup" pada hari Sabtu dan Minggu.
     */
    public function test_market_status_helper_returns_tutup_on_saturday_and_sunday(): void
    {
        // Test Sabtu 17 Okt 2026
        Carbon::setTestNow(Carbon::create(2026, 10, 17, 10, 30, 0, 'Asia/Jakarta'));
        $satStatus = market_status();
        $this->assertEquals('Tutup', $satStatus['label']);
        $this->assertFalse($satStatus['is_open']);
        $this->assertStringContainsStringIgnoringCase('tutup', $satStatus['message']);
        $this->assertStringContainsString('Senin', $satStatus['next_open']);

        // Test Minggu 18 Okt 2026
        Carbon::setTestNow(Carbon::create(2026, 10, 18, 14, 0, 0, 'Asia/Jakarta'));
        $sunStatus = market_status();
        $this->assertEquals('Tutup', $sunStatus['label']);
        $this->assertFalse($sunStatus['is_open']);
        $this->assertStringContainsStringIgnoringCase('tutup', $sunStatus['message']);

        // Reset
        Carbon::setTestNow();
    }

    /**
     * 7. Tidak ada teks "Real-Time" atau "Live" pada respons HTML dashboard.
     */
    public function test_no_real_time_or_live_text_in_dashboard_html_response(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $html = $response->getContent();

        $this->assertStringNotContainsString('Real-Time', $html, 'Dashboard HTML must not contain "Real-Time"');
        $this->assertStringNotContainsString('Live', $html, 'Dashboard HTML must not contain "Live"');
    }
}
