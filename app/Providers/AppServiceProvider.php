<?php

namespace App\Providers;

use App\Models\Stock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Services\OrderBookProvider::class, \App\Services\SeedOrderBookProvider::class);
    }

    public function boot(): void
    {
        // Bagikan data pasar dinamis ke SEMUA view
        View::composer('*', function (\Illuminate\View\View $view) {
            $ihsgConfig      = config('market.ihsg', []);
            $usdIdrConfig    = config('market.usdidr', []);
            $estimatedQuotes = config('market.estimated_quotes', []);

            // Bangun ticker bar dari database; fallback ke estimated_quotes jika DB belum punya data delayed/verified
            $tickerItems = Cache::remember('market_ticker_items', 10, function () use ($ihsgConfig, $usdIdrConfig, $estimatedQuotes) {
                $items = [];

                // 1. IHSG (tetap dari config)
                $items[] = [
                    'label'    => 'IHSG',
                    'price'    => number_format($ihsgConfig['close'] ?? 5185.10, 2, ',', '.'),
                    'change'   => number_format($ihsgConfig['change'] ?? -678.67, 2, ',', '.'),
                    'pct'      => (float) ($ihsgConfig['pct'] ?? -11.57),
                    'verified' => true,
                    'source'   => 'verified',
                ];

                // 2. Saham utama: BBCA, BBRI, BMRI, BBNI, ASII, TLKM
                $symbols = ['BBCA', 'BBRI', 'BMRI', 'BBNI', 'ASII', 'TLKM'];
                $dbStocks = Stock::whereIn('symbol', array_map(fn($s) => $s . '.JK', $symbols))
                    ->get()
                    ->keyBy('clean_symbol');

                foreach ($symbols as $sym) {
                    $stock = $dbStocks->get($sym);
                    $fullSym = $sym . '.JK';
                    $est = $estimatedQuotes[$fullSym] ?? null;

                    // Prioritas: database jika punya data delayed atau verified
                    if ($stock && $stock->current_price > 0 && in_array($stock->data_source, ['verified', 'delayed'])) {
                        $items[] = [
                            'label'    => $sym,
                            'price'    => number_format($stock->current_price, 0, ',', '.'),
                            'change'   => ($stock->change_price >= 0 ? '+' : '') . number_format($stock->change_price, 0, ',', '.'),
                            'pct'      => (float) $stock->change_percent,
                            'verified' => $stock->data_source === 'verified',
                            'source'   => $stock->data_source,
                        ];
                    } elseif ($est) {
                        // Pakai estimated_quotes jika database belum punya delayed
                        $items[] = [
                            'label'    => $sym,
                            'price'    => number_format($est['close'], 0, ',', '.'),
                            'change'   => ($est['change'] >= 0 ? '+' : '') . number_format($est['change'], 0, ',', '.'),
                            'pct'      => (float) $est['pct'],
                            'verified' => false,
                            'source'   => 'estimate',
                        ];
                    } elseif ($stock && $stock->current_price > 0) {
                        $items[] = [
                            'label'    => $sym,
                            'price'    => number_format($stock->current_price, 0, ',', '.'),
                            'change'   => ($stock->change_price >= 0 ? '+' : '') . number_format($stock->change_price, 0, ',', '.'),
                            'pct'      => (float) $stock->change_percent,
                            'verified' => false,
                            'source'   => $stock->data_source ?? 'simulated',
                        ];
                    }
                }

                // 3. USD/IDR (tetap dari config)
                $items[] = [
                    'label'    => 'USD/IDR',
                    'price'    => $usdIdrConfig['display'] ?? '18.027',
                    'change'   => '',
                    'pct'      => 0,
                    'verified' => true,
                    'source'   => 'verified',
                ];

                return $items;
            });

            $view->with([
                'marketConfig'      => config('market'),
                'ihsg'              => $ihsgConfig,
                'marketTicker'      => $tickerItems,
                'marketOpen'        => config('market.market_open', false),
                'marketAsOf'        => config('market.session', ''),
                'totalActiveStocks' => Cache::remember(
                    'total_active_stocks', 300, fn () => Stock::where('is_active', true)->count()
                ),
            ]);
        });
    }
}
