<?php

namespace App\Providers;

use App\Models\Stock;
use App\Services\MarketStatusService;
use App\Services\OrderBookProvider;
use App\Services\SeedOrderBookProvider;
use App\Services\YahooFinanceService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderBookProvider::class, SeedOrderBookProvider::class);
    }

    public function boot(): void
    {
        // Bagikan data pasar dinamis ke SEMUA view
        View::composer('*', function (\Illuminate\View\View $view) {
            $marketStatus = MarketStatusService::getStatus();
            $isMarketOpen = $marketStatus->isOpen;
            config(['market.market_open' => $isMarketOpen]);

            $ihsgConfig = config('market.ihsg', []);
            $usdIdrConfig = config('market.usdidr', []);
            $estimatedQuotes = config('market.estimated_quotes', []);

            // Aturan sumber IHSG:
            // Saat pasar tutup: pakai penutupan terakhir terverifikasi dari config/market.php (5.185,10 pada 16 Okt 2026)
            // Saat pasar buka: pakai Yahoo (^JKSE) yang tertunda
            $currentIhsg = $ihsgConfig;
            $currentIhsg['data_source'] = 'verified';
            $currentIhsg['source_label'] = 'Terverifikasi';

            if ($isMarketOpen && ! app()->environment('testing')) {
                try {
                    $yfService = app(YahooFinanceService::class);
                    $quote = $yfService->getQuote('^JKSE', 30);
                    if ($quote && ! empty($quote['price']) && $quote['price'] > 0) {
                        $currentIhsg['close'] = (float) $quote['price'];
                        $currentIhsg['change'] = (float) $quote['change'];
                        $currentIhsg['pct'] = (float) $quote['pct'];
                        $currentIhsg['open'] = (float) $quote['open'];
                        $currentIhsg['high'] = (float) $quote['high'];
                        $currentIhsg['low'] = (float) $quote['low'];
                        $currentIhsg['prev_close'] = (float) $quote['prev_close'];
                        $currentIhsg['data_source'] = 'delayed';
                        $currentIhsg['source_label'] = 'Tertunda ~15 mnt';
                    }

                    Cache::remember('ticker_stocks_live_sync', 30, function () use ($yfService) {
                        $symbols = ['BBCA.JK', 'BBRI.JK', 'BMRI.JK', 'BBNI.JK', 'ASII.JK', 'TLKM.JK'];
                        $batch = $yfService->getBatchQuotes($symbols, 30);
                        if (! empty($batch)) {
                            $stocks = Stock::whereIn('symbol', array_keys($batch))->get()->keyBy('symbol');
                            foreach ($batch as $sym => $q) {
                                $st = $stocks->get($sym);
                                if ($st && $st->data_source !== 'verified' && ! empty($q['price']) && $q['price'] > 0) {
                                    $close = (float) $q['price'];
                                    $prev = (float) ($q['prev_close'] ?: $close);
                                    $st->update([
                                        'current_price' => $close,
                                        'previous_close' => $prev,
                                        'change_price' => round($close - $prev, 2),
                                        'change_percent' => $prev > 0 ? round(($close - $prev) / $prev * 100, 2) : 0,
                                        'day_high' => (float) $q['high'],
                                        'day_low' => (float) $q['low'],
                                        'volume' => (int) $q['volume'],
                                        'data_source' => 'delayed',
                                    ]);
                                }
                            }
                        }

                        return true;
                    });
                } catch (\Throwable $e) {
                    // Fallback tetap ke data verifikasi penutupan
                }
            }

            // Bangun ticker bar dari database; fallback ke estimated_quotes jika DB belum punya data delayed/verified
            $tickerItems = Cache::remember('market_ticker_items', 10, function () use ($currentIhsg, $usdIdrConfig, $estimatedQuotes) {
                $items = [];

                // 1. IHSG
                $items[] = [
                    'label' => 'IHSG',
                    'price' => number_format($currentIhsg['close'] ?? 5185.10, 2, ',', '.'),
                    'change' => number_format($currentIhsg['change'] ?? -678.67, 2, ',', '.'),
                    'pct' => (float) ($currentIhsg['pct'] ?? -11.57),
                    'verified' => ($currentIhsg['data_source'] ?? '') === 'verified',
                    'source' => $currentIhsg['data_source'] ?? 'verified',
                ];

                // 2. Saham utama: BBCA, BBRI, BMRI, BBNI, ASII, TLKM
                $symbols = ['BBCA', 'BBRI', 'BMRI', 'BBNI', 'ASII', 'TLKM'];
                $dbStocks = Stock::whereIn('symbol', array_map(fn ($s) => $s.'.JK', $symbols))
                    ->get()
                    ->keyBy('clean_symbol');

                foreach ($symbols as $sym) {
                    $stock = $dbStocks->get($sym);
                    $fullSym = $sym.'.JK';
                    $est = $estimatedQuotes[$fullSym] ?? null;

                    // Prioritas: database jika punya data delayed atau verified
                    if ($stock && $stock->current_price > 0 && in_array($stock->data_source, ['verified', 'delayed'])) {
                        $items[] = [
                            'label' => $sym,
                            'price' => number_format($stock->current_price, 0, ',', '.'),
                            'change' => ($stock->change_price >= 0 ? '+' : '').number_format($stock->change_price, 0, ',', '.'),
                            'pct' => (float) $stock->change_percent,
                            'verified' => $stock->data_source === 'verified',
                            'source' => $stock->data_source,
                        ];
                    } elseif ($est) {
                        // Pakai estimated_quotes jika database belum punya delayed
                        $items[] = [
                            'label' => $sym,
                            'price' => number_format($est['close'], 0, ',', '.'),
                            'change' => ($est['change'] >= 0 ? '+' : '').number_format($est['change'], 0, ',', '.'),
                            'pct' => (float) $est['pct'],
                            'verified' => false,
                            'source' => 'estimate',
                        ];
                    } elseif ($stock && $stock->current_price > 0) {
                        $items[] = [
                            'label' => $sym,
                            'price' => number_format($stock->current_price, 0, ',', '.'),
                            'change' => ($stock->change_price >= 0 ? '+' : '').number_format($stock->change_price, 0, ',', '.'),
                            'pct' => (float) $stock->change_percent,
                            'verified' => false,
                            'source' => $stock->data_source ?? 'simulated',
                        ];
                    }
                }

                // 3. USD/IDR (tetap dari config)
                $items[] = [
                    'label' => 'USD/IDR',
                    'price' => $usdIdrConfig['display'] ?? '18.027',
                    'change' => '',
                    'pct' => 0,
                    'verified' => true,
                    'source' => 'verified',
                ];

                return $items;
            });

            $view->with([
                'marketConfig' => config('market'),
                'ihsg' => $currentIhsg,
                'marketTicker' => $tickerItems,
                'marketOpen' => $isMarketOpen,
                'marketStatus' => $marketStatus,
                'marketAsOf' => config('market.session', ''),
                'totalActiveStocks' => Cache::remember(
                    'total_active_stocks', 300, fn () => Stock::where('is_active', true)->count()
                ),
            ]);
        });
    }
}
