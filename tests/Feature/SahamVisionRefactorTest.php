<?php

namespace Tests\Feature;

use App\Models\Signal;
use App\Models\Stock;
use App\Services\BybitService;
use App\Services\ConfluenceSignalEngine;
use App\Services\TwelveDataService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SahamVisionRefactorTest extends TestCase
{
    /**
     * 1. Pencarian MERI tidak menemukan baris keliru sementara MERK dan SMGA ditemukan.
     */
    public function test_search_meri_returns_nothing_while_merk_and_smga_are_found(): void
    {
        // MERI must not exist in database
        $this->assertEquals(0, Stock::where('symbol', 'LIKE', '%MERI%')->count());

        // API search for MERI must return empty results
        $meriSearch = $this->getJson('/api/v1/search?q=MERI');
        $meriSearch->assertStatus(200);
        $meriData = $meriSearch->json('data') ?? $meriSearch->json();
        $this->assertEmpty($meriData);

        // MERK must exist and be searchable
        $merk = Stock::where('symbol', 'LIKE', '%MERK%')->first();
        $this->assertNotNull($merk, 'Stock MERK should exist in database.');
        $merkSearch = $this->getJson('/api/v1/search?q=MERK');
        $merkSearch->assertStatus(200);
        $merkResults = collect($merkSearch->json('data') ?? $merkSearch->json());
        $this->assertTrue($merkResults->contains(fn ($item) => str_contains($item['symbol'], 'MERK')));

        // SMGA must exist and be searchable
        $smga = Stock::where('symbol', 'LIKE', '%SMGA%')->first();
        $this->assertNotNull($smga, 'Stock SMGA should exist in database.');
        $smgaSearch = $this->getJson('/api/v1/search?q=SMGA');
        $smgaSearch->assertStatus(200);
        $smgaResults = collect($smgaSearch->json('data') ?? $smgaSearch->json());
        $this->assertTrue($smgaResults->contains(fn ($item) => str_contains($item['symbol'], 'SMGA')));
    }

    /**
     * 2. Sinyal BUY pada saham memenuhi urutan level dan fraksi BEI.
     */
    public function test_buy_signal_on_idx_satisfies_level_ordering_and_bei_fractions(): void
    {
        $engine = app(ConfluenceSignalEngine::class);

        // Helper to check BEI fraction correctness
        $checkFraction = function (float $price): int {
            if ($price < 200) {
                return 1;
            } elseif ($price < 500) {
                return 2;
            } elseif ($price < 2000) {
                return 5;
            } elseif ($price < 5000) {
                return 10;
            } else {
                return 25;
            }
        };

        // Test with multiple price ranges
        $testPrices = [120.0, 350.0, 1450.0, 3200.0, 9500.0];

        foreach ($testPrices as $lastPrice) {
            $stock = Stock::firstOrNew(['symbol' => "TEST_{$lastPrice}.JK"]);
            $stock->name = "Test Stock {$lastPrice}";
            $stock->category = 'idx';
            $stock->current_price = $lastPrice;

            // Generate synthetic bullish candles
            $candles = [];
            $base = $lastPrice * 0.90;
            for ($i = 60; $i >= 0; $i--) {
                $p = $base + (($lastPrice - $base) * ((60 - $i) / 60));
                $candles[] = [
                    'date' => date('Y-m-d', strtotime("-{$i} days")),
                    'open' => (float) ($p * 0.99),
                    'high' => (float) ($p * 1.01),
                    'low' => (float) ($p * 0.98),
                    'close' => (float) $p,
                    'volume' => 1000000,
                ];
            }

            $analysis = $engine->analyze($stock, $candles);

            if (in_array($analysis['signal_type'], ['STRONG BUY', 'BUY'])) {
                $cutLoss = (float) $analysis['stop_loss'];
                $entryPrice = (float) $analysis['entry_price'];
                $tp1 = (float) $analysis['take_profit_1'];
                $tp2 = (float) $analysis['take_profit_2'];
                $tp3 = (float) $analysis['take_profit_3'];

                // Strict ordering: cut_loss < entry <= last_price < TP1 < TP2 < TP3
                $this->assertLessThan($entryPrice, $cutLoss, "Cut loss ($cutLoss) must be < entry ($entryPrice)");
                $this->assertLessThanOrEqual($lastPrice, $entryPrice, "Entry ($entryPrice) must be <= lastPrice ($lastPrice)");
                $this->assertGreaterThan($lastPrice, $tp1, "TP1 ($tp1) must be > lastPrice ($lastPrice)");
                $this->assertGreaterThan($tp1, $tp2, "TP2 ($tp2) must be > TP1 ($tp1)");
                $this->assertGreaterThan($tp2, $tp3, "TP3 ($tp3) must be > TP2 ($tp2)");

                // Check BEI fractions and minimum price 50
                foreach ([$cutLoss, $entryPrice, $tp1, $tp2, $tp3] as $level) {
                    $this->assertGreaterThanOrEqual(50, $level, "Level $level must be >= 50");
                    $step = $checkFraction($level);
                    $this->assertEquals(0, fmod($level, $step), "Level $level must be multiple of fraction $step");
                }
            }
        }
    }

    /**
     * 3. Tidak ada SELL untuk idx.
     */
    public function test_no_sell_signals_for_idx_category(): void
    {
        // 1. Verify in database: no IDX stock has SELL or STRONG SELL
        $invalidDbSignals = Signal::whereHas('stock', fn ($q) => $q->where('category', 'idx'))
            ->whereIn('signal_type', ['SELL', 'STRONG SELL'])
            ->count();
        $this->assertEquals(0, $invalidDbSignals, 'Database must not contain SELL or STRONG SELL signals for IDX stocks.');

        // 2. Verify ConfluenceSignalEngine never outputs SELL for IDX stocks even with steep downtrend
        $engine = app(ConfluenceSignalEngine::class);

        $stock = Stock::firstOrNew(['symbol' => 'BEAR.JK']);
        $stock->name = 'Bearish IDX Stock';
        $stock->category = 'idx';
        $stock->current_price = 1000.0;

        // Generate steep bearish candles
        $candles = [];
        $start = 3000.0;
        for ($i = 60; $i >= 0; $i--) {
            $p = $start - (2000.0 * ((60 - $i) / 60));
            $candles[] = [
                'date' => date('Y-m-d', strtotime("-{$i} days")),
                'open' => (float) ($p * 1.02),
                'high' => (float) ($p * 1.03),
                'low' => (float) ($p * 0.97),
                'close' => (float) $p,
                'volume' => 500000,
            ];
        }

        $analysis = $engine->analyze($stock, $candles);

        $this->assertNotEquals('SELL', $analysis['signal_type'], 'IDX stock signal must not be SELL.');
        $this->assertNotEquals('STRONG SELL', $analysis['signal_type'], 'IDX stock signal must not be STRONG SELL.');
        $this->assertContains($analysis['signal_type'], ['STRONG BUY', 'BUY', 'NEUTRAL', 'AVOID']);
    }

    /**
     * 4. Paper trading menolak SELL untuk saham dan menerima untuk forex.
     */
    public function test_paper_trading_rejects_sell_for_stocks_and_accepts_for_forex(): void
    {
        // IDX stock (long_only)
        $idxStock = Stock::where('category', 'idx')->first();
        if (! $idxStock) {
            $idxStock = Stock::create([
                'symbol' => 'TESTIDX.JK',
                'name' => 'Test IDX',
                'category' => 'idx',
                'current_price' => 5000,
                'is_active' => true,
            ]);
        }

        $idxSellResponse = $this->post(route('paper-trading.store'), [
            'stock_id' => $idxStock->id,
            'trade_type' => 'SELL',
            'shares_count' => 100,
            'entry_price' => 5000,
        ]);

        $idxSellResponse->assertSessionHas('error');
        $this->assertDatabaseMissing('paper_trades', [
            'stock_id' => $idxStock->id,
            'trade_type' => 'SELL',
            'status' => 'OPEN',
        ]);

        // Forex pair (long_short)
        $forexStock = Stock::where('category', 'forex')->first();
        if (! $forexStock) {
            $forexStock = Stock::create([
                'symbol' => 'EURUSD',
                'provider_symbol' => 'EUR/USD',
                'name' => 'EUR / USD',
                'category' => 'forex',
                'current_price' => 1.0850,
                'is_active' => true,
            ]);
        }

        $forexSellResponse = $this->post(route('paper-trading.store'), [
            'stock_id' => $forexStock->id,
            'trade_type' => 'SELL',
            'shares_count' => 1,
            'entry_price' => 1.0850,
        ]);

        $forexSellResponse->assertSessionHas('success');
        $this->assertDatabaseHas('paper_trades', [
            'stock_id' => $forexStock->id,
            'trade_type' => 'SELL',
            'status' => 'OPEN',
        ]);
    }

    /**
     * 5. forex:import-pairs menghasilkan EURUSD dengan provider_symbol "EUR/USD" dan XAUUSD tanpa duplikat.
     */
    public function test_forex_import_pairs_command_with_http_fake(): void
    {
        Http::fake([
            'https://api.twelvedata.com/forex_pairs*' => Http::response([
                'data' => [
                    [
                        'symbol' => 'EUR/USD',
                        'currency_group' => 'Major',
                        'currency_base' => 'EUR',
                        'currency_quote' => 'USD',
                    ],
                    [
                        'symbol' => 'USD/JPY',
                        'currency_group' => 'Major',
                        'currency_base' => 'USD',
                        'currency_quote' => 'JPY',
                    ],
                ],
                'status' => 'ok',
            ], 200),
            'https://api.twelvedata.com/commodities*' => Http::response([
                'data' => [
                    [
                        'symbol' => 'XAU/USD',
                        'category' => 'Metals',
                        'name' => 'Gold',
                    ],
                    [
                        'symbol' => 'XAU/USD', // Intentional duplicate
                        'category' => 'Metals',
                        'name' => 'Gold Duplicate',
                    ],
                    [
                        'symbol' => 'XAG/USD',
                        'category' => 'Metals',
                        'name' => 'Silver',
                    ],
                ],
                'status' => 'ok',
            ], 200),
        ]);

        $exitCode = Artisan::call('forex:import-pairs');
        $this->assertEquals(0, $exitCode);

        // Assert EURUSD exists with provider_symbol EUR/USD
        $eurusd = Stock::where('symbol', 'EURUSD')->first();
        $this->assertNotNull($eurusd);
        $this->assertEquals('EUR/USD', $eurusd->provider_symbol);
        $this->assertEquals('Major', $eurusd->currency_group);
        $this->assertEquals(0.0001, (float) $eurusd->pip_size);
        $this->assertEquals('forex', $eurusd->category);

        // Assert XAUUSD exists with provider_symbol XAU/USD and no duplicate
        $xauusdCount = Stock::where('symbol', 'XAUUSD')->count();
        $this->assertEquals(1, $xauusdCount, 'XAUUSD must not have duplicate records');

        $xauusd = Stock::where('symbol', 'XAUUSD')->first();
        $this->assertEquals('XAU/USD', $xauusd->provider_symbol);
        $this->assertEquals('Metals', $xauusd->currency_group);
        $this->assertEquals(0.01, (float) $xauusd->pip_size);
        $this->assertEquals('commodity', $xauusd->category);
    }

    /**
     * 6. Kunci API tidak muncul di HTML maupun JSON.
     */
    public function test_api_keys_do_not_appear_in_html_or_json_responses(): void
    {
        $fakeApiKey = 'SECRET_TEST_TWELVE_KEY_12345';
        $fakeBybitKey = 'SECRET_BYBIT_KEY_99999';
        $fakeBybitSecret = 'SECRET_BYBIT_SECRET_88888';
        Config::set('services.twelvedata.key', $fakeApiKey);
        Config::set('services.bybit.key', $fakeBybitKey);
        Config::set('services.bybit.secret', $fakeBybitSecret);

        // Check HTML pages
        $pages = [
            '/',
            '/signals',
            '/screener',
            '/forex',
            '/stocks/BBCA',
        ];

        foreach ($pages as $url) {
            $response = $this->get($url);
            $response->assertStatus(200);
            $response->assertDontSee($fakeApiKey, false);
            $response->assertDontSee($fakeBybitKey, false);
            $response->assertDontSee($fakeBybitSecret, false);
        }

        // Check JSON API endpoints
        $jsonEndpoints = [
            '/api/v1/overview',
            '/api/v1/quote/BBCA',
            '/api/v1/quotes?symbols=BBCA,BBRI',
            '/api/v1/orderbook/BBCA',
            '/api/v1/search?q=BCA',
        ];

        foreach ($jsonEndpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $response->assertStatus(200);
            $content = (string) $response->getContent();
            $this->assertStringNotContainsString($fakeApiKey, $content);
            $this->assertStringNotContainsString($fakeBybitKey, $content);
            $this->assertStringNotContainsString($fakeBybitSecret, $content);
        }
    }

    /**
     * 7. Twelve Data jatuh ke simulasi saat 429.
     */
    public function test_twelve_data_falls_back_to_simulation_on_429(): void
    {
        Http::fake([
            'https://api.twelvedata.com/*' => Http::response([
                'message' => 'Rate limit exceeded',
                'code' => 429,
            ], 429),
        ]);

        $service = app(TwelveDataService::class);
        $quote = $service->quote('EUR/USD');

        $this->assertIsArray($quote);
        $this->assertEquals('EURUSD', $quote['symbol']);
        $this->assertEquals('EUR/USD', $quote['provider_symbol']);
        $this->assertEquals('estimate', $quote['data_source']);
        $this->assertEquals('Estimasi', $quote['badge_label']);
        $this->assertIsNumeric($quote['price']);
        $this->assertGreaterThan(0, $quote['price']);
    }

    /**
     * 8. BybitService mem-parse ticker dan fallback saat error.
     */
    public function test_bybit_service_parses_ticker_and_falls_back_gracefully(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'symbol=EURUSD')) {
                return Http::response([
                    'retCode' => 0,
                    'retMsg' => 'OK',
                    'result' => [
                        'category' => 'linear',
                        'list' => [
                            [
                                'symbol' => 'EURUSD',
                                'lastPrice' => '1.08550',
                                'prevPrice24h' => '1.08000',
                                'price24hPcnt' => '0.00509',
                                'highPrice24h' => '1.08900',
                                'lowPrice24h' => '1.07900',
                                'bid1Price' => '1.08540',
                                'ask1Price' => '1.08560',
                            ],
                        ],
                    ],
                ], 200);
            }

            return Http::response(['retCode' => 10001, 'retMsg' => 'error'], 500);
        });

        $service = app(BybitService::class);
        $quote = $service->quote('EURUSD');

        $this->assertNotNull($quote);
        $this->assertEquals('EURUSD', $quote['symbol']);
        $this->assertEquals(1.0855, $quote['price']);
        $this->assertEquals(1.0854, $quote['bid']);
        $this->assertEquals(1.0856, $quote['ask']);
        $this->assertEquals(2.0, $quote['spread']); // (1.08560 - 1.08540) / 0.0001 = 2.0 pips

        // Test fallback saat network / HTTP error
        Cache::forget('bybit_quote_GBPUSD');
        $quoteFail = $service->quote('GBPUSD');
        $this->assertNull($quoteFail);
    }

    /**
     * 9. Screener hanya menampilkan aset fokus investasi dan menyinkronkan data harga akurat.
     */
    public function test_screener_filters_for_investable_universe_and_accurate_data(): void
    {
        $response = $this->get('/screener');
        $response->assertStatus(200);
        $response->assertSee('Screener Saham &amp; Forex Pilihan Investasi', false);
        $response->assertSee('Pilihan Utama');

        // Pastikan saham Pemantauan Khusus (FCA/Notasi Khusus) tidak muncul di screener
        $fcaStock = Stock::where('board', 'Pemantauan Khusus')->first();
        if ($fcaStock) {
            $response->assertDontSee($fcaStock->clean_symbol.'<', false);
        }

        // Test preset Blue Chips
        $blueChips = $this->get('/screener?preset=BLUE_CHIPS');
        $blueChips->assertStatus(200);
        $blueChips->assertSee('Blue Chips');

        // Test preset Bandar Accumulation
        $bandar = $this->get('/screener?preset=BANDAR_ACCUMULATION');
        $bandar->assertStatus(200);
        $bandar->assertSee('Akumulasi Bandar');

        // Test preset Valuasi Murah
        $div = $this->get('/screener?preset=DIVIDEND_VALUE');
        $div->assertStatus(200);
        $div->assertSee('Valuasi Murah');

        // Test kategori forex hanya menampilkan pair utama/likuid, bukan ribuan cross eksotik
        $fxResponse = $this->get('/screener?category=forex');
        $fxResponse->assertStatus(200);
        $fxResponse->assertDontSee('USD/VND');
        $fxResponse->assertDontSee('EUR/XAF');

        // Pastikan link untuk forex mengarah ke /forex/ dan saham mengarah ke /stocks/
        $content = (string) $response->getContent();
        if (str_contains($content, 'EURUSD')) {
            $this->assertStringContainsString('/forex/EURUSD', $content);
        }
        if (str_contains($content, 'BBCA')) {
            $this->assertStringContainsString('/stocks/BBCA', $content);
        }
    }

    /**
     * 10. Pemisahan ketat sinyal saham IDX dan Forex & Logam Mulia.
     */
    public function test_strict_separation_between_stock_and_forex_signals(): void
    {
        // 1. Sinyal Saham (/signals) must only display IDX stocks and never display Forex pairs
        $stockResponse = $this->get('/signals');
        $stockResponse->assertStatus(200);
        $stockResponse->assertSee('Pusat Sinyal Saham Indonesia');
        $stockResponse->assertViewHas('signals', function ($signals) {
            foreach ($signals as $s) {
                if ($s->stock && $s->stock->category !== 'idx') {
                    return false;
                }
            }

            return true;
        });

        // 2. Sinyal Forex (/forex/signals) must only display Forex/Commodities and never display IDX stocks
        $forexResponse = $this->get('/forex/signals');
        $forexResponse->assertStatus(200);
        $forexResponse->assertSee('Sinyal Forex &amp; Logam Mulia', false);
        $forexResponse->assertViewHas('signals', function ($signals) {
            foreach ($signals as $s) {
                if ($s->stock && ! in_array($s->stock->category, ['forex', 'commodity'], true)) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * 11. Saham papan Pemantauan Khusus (FCA/Notasi Khusus) selalu HINDARI (AVOID) dan tidak pernah BUY.
     */
    public function test_pemantauan_khusus_stocks_always_avoid_and_never_buy(): void
    {
        $engine = app(ConfluenceSignalEngine::class);

        $stock = Stock::firstOrNew(['symbol' => 'SUSP.JK']);
        $stock->name = 'Suspended Stock';
        $stock->category = 'idx';
        $stock->board = 'Pemantauan Khusus';
        $stock->current_price = 100.0;

        // Perfect bullish candles
        $candles = [];
        for ($i = 60; $i >= 0; $i--) {
            $candles[] = [
                'date' => date('Y-m-d', strtotime("-{$i} days")),
                'open' => 95.0,
                'high' => 105.0,
                'low' => 95.0,
                'close' => 100.0,
                'volume' => 10000000,
            ];
        }

        $analysis = $engine->analyze($stock, $candles);

        $this->assertEquals('AVOID', $analysis['signal_type'], 'Pemantauan Khusus stock must strictly produce AVOID.');
        $this->assertEquals(30, $analysis['confidence_score']);
        $this->assertStringContainsString('Pemantauan Khusus', $analysis['rationale']);
    }

    /**
     * 12. Saham yang anjlok parah (Top Loser intraday <= -3.5%) tidak boleh disarankan BUY.
     */
    public function test_severe_top_loser_stock_never_recommended_to_buy(): void
    {
        $engine = app(ConfluenceSignalEngine::class);

        $stock = Stock::firstOrNew(['symbol' => 'LOSER.JK']);
        $stock->name = 'Top Loser Stock';
        $stock->category = 'idx';
        $stock->board = 'Utama';
        $stock->current_price = 1000.0;
        $stock->change_percent = -5.0; // severe drop of -5%

        // Even if historical candles looked previously good
        $candles = [];
        for ($i = 60; $i >= 0; $i--) {
            $candles[] = [
                'date' => date('Y-m-d', strtotime("-{$i} days")),
                'open' => 990.0,
                'high' => 1020.0,
                'low' => 980.0,
                'close' => 1000.0,
                'volume' => 500000,
            ];
        }

        $analysis = $engine->analyze($stock, $candles);

        $this->assertNotEquals('BUY', $analysis['signal_type'], 'Severe intraday loser must not get BUY.');
        $this->assertNotEquals('STRONG BUY', $analysis['signal_type'], 'Severe intraday loser must not get STRONG BUY.');
        $this->assertContains($analysis['signal_type'], ['AVOID', 'NEUTRAL']);
    }

    /**
     * 13. Saham yang disuspend atau dalam Pemantauan Khusus tidak pernah muncul di Sinyal, Screener, atau Pencarian.
     */
    public function test_suspended_stocks_strictly_excluded_from_search_signals_and_screener(): void
    {
        $suspended = Stock::where('board', 'Pemantauan Khusus')->first();
        if ($suspended) {
            $this->assertTrue($suspended->isSuspended());

            // 1. Search API must not return it
            $search = $this->getJson('/api/v1/search?q='.$suspended->clean_symbol);
            $search->assertStatus(200);
            $results = collect($search->json('data') ?? $search->json());
            $this->assertFalse($results->contains(fn ($item) => $item['symbol'] === $suspended->symbol || $item['symbol'] === $suspended->clean_symbol));

            // 2. Sinyal Akurat page must not show it
            $signals = $this->get('/signals');
            $signals->assertStatus(200);
            $signals->assertDontSee('>'.$suspended->clean_symbol.'<', false);

            // 3. Screener page must not show it
            $screener = $this->get('/screener');
            $screener->assertStatus(200);
            $screener->assertDontSee('>'.$suspended->clean_symbol.'<', false);
        }

        // Verify inactive stock is also considered suspended
        $inactive = Stock::where('is_active', false)->first();
        if ($inactive) {
            $this->assertTrue($inactive->isSuspended());
        }

        // Verify IDX stock with board = NULL is considered suspended (orphan not in BEI CSV)
        $orphan = new Stock(['symbol' => 'TEST.JK', 'category' => 'idx', 'board' => null, 'is_active' => true]);
        $this->assertTrue($orphan->isSuspended(), 'IDX stock with NULL board should be suspended');

        // Verify non-IDX stock with board = NULL is NOT considered suspended
        $forex = new Stock(['symbol' => 'EURUSD', 'category' => 'forex', 'board' => null, 'is_active' => true]);
        $this->assertFalse($forex->isSuspended(), 'Non-IDX stock with NULL board should not be suspended');
    }

    /**
     * 14. Target persentase sinyal (TP 1, 2, 3 dan Cut Loss) serta pendeteksi status HIT.
     */
    public function test_signal_target_percentages_and_hit_indicators(): void
    {
        $stock = Stock::where('symbol', 'BBCA.JK')->first() ?? Stock::first();
        $this->assertNotNull($stock);

        $signal = new Signal([
            'stock_id' => $stock->id,
            'signal_type' => 'STRONG BUY',
            'entry_price' => 10000,
            'take_profit_1' => 10200, // +2.0%
            'take_profit_2' => 10500, // +5.0%
            'take_profit_3' => 10800, // +8.0%
            'stop_loss' => 9700,     // -3.0%
            'status' => 'ACTIVE',
        ]);
        $signal->setRelation('stock', $stock);

        // Assert percentage calculations
        $this->assertEquals(2.0, $signal->tp1_pct);
        $this->assertEquals(5.0, $signal->tp2_pct);
        $this->assertEquals(8.0, $signal->tp3_pct);
        $this->assertEquals(-3.0, $signal->sl_pct);

        // Test Hit status when stock price reaches targets
        $stock->current_price = 10000;
        $stock->day_high = 10100;
        $stock->day_low = 9950;
        $this->assertFalse($signal->isTp1Hit());
        $this->assertFalse($signal->isTp2Hit());
        $this->assertFalse($signal->isTp3Hit());
        $this->assertFalse($signal->isSlHit());

        // Price rises and day_high touches TP 1
        $stock->day_high = 10225;
        $this->assertTrue($signal->isTp1Hit());
        $this->assertFalse($signal->isTp2Hit());

        // Price rises and day_high touches TP 2
        $stock->day_high = 10550;
        $this->assertTrue($signal->isTp2Hit());

        // Price touches stop loss
        $stock->day_low = 9650;
        $this->assertTrue($signal->isSlHit());
    }

    /**
     * 15. Sparkline intraday (range=1D) menyediakan data grafik mini chart jam bursa.
     */
    public function test_intraday_sparklines_for_watchlist_mini_charts(): void
    {
        $response = $this->getJson('/api/v1/sparklines?symbols=BBCA.JK&range=1D');
        $response->assertStatus(200);

        $data = $response->json();
        $this->assertArrayHasKey('BBCA.JK', $data);
        $spark = $data['BBCA.JK'];

        $this->assertArrayHasKey('points', $spark);
        $this->assertArrayHasKey('direction', $spark);
        $this->assertArrayHasKey('svg_points', $spark);
        $this->assertArrayHasKey('baseline_y', $spark);
        $this->assertIsArray($spark['points']);
        $this->assertNotEmpty($spark['points']);
        $this->assertIsString($spark['svg_points']);
        $this->assertIsNumeric($spark['baseline_y']);
    }
}
