<?php

namespace App\Providers;

use App\Models\Stock;
use App\Services\MarketDataManager;
use App\Services\MarketStatusService;
use App\Services\OrderBookProvider;
use App\Services\SeedOrderBookProvider;
use Carbon\Carbon;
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
        // Bagikan data pasar dinamis ke SEMUA view melalui MarketDataManager
        View::composer('*', function (\Illuminate\View\View $view) {
            $marketStatus = MarketStatusService::getStatus();
            $isMarketOpen = $marketStatus->isOpen;
            config(['market.market_open' => $isMarketOpen]);

            /** @var MarketDataManager $mdm */
            $mdm = app(MarketDataManager::class);

            // 1. Ambil Quote Realtime/Delayed IHSG
            $ihsgQuote = Cache::remember('app_ihsg_quote', 15, function () use ($mdm) {
                return $mdm->getQuote('^JKSE');
            });

            $ihsgData = $ihsgQuote['data'] ?? [];
            $ihsgSource = $ihsgQuote['source'] ?? 'none';
            $ihsgAsOf = $ihsgQuote['as_of'] ?? Carbon::now('Asia/Jakarta')->toIso8601String();

            $currentIhsg = [
                'close' => (float) ($ihsgData['price'] ?? 0),
                'change' => (float) ($ihsgData['change'] ?? 0),
                'pct' => (float) ($ihsgData['pct'] ?? 0),
                'open' => (float) ($ihsgData['open'] ?? 0),
                'high' => (float) ($ihsgData['high'] ?? 0),
                'low' => (float) ($ihsgData['low'] ?? 0),
                'prev_close' => (float) ($ihsgData['prev_close'] ?? 0),
                'data_source' => $ihsgSource,
                'source_label' => match ($ihsgSource) {
                    'goapi' => 'GoAPI Live',
                    'yahoo' => 'Yahoo Finance (~15m)',
                    'db' => 'Dataset Lokal',
                    default => 'Tidak Tersedia',
                },
                'as_of' => $ihsgAsOf,
                'foreign_flow_value' => 0,
                'foreign_flow_display' => 'N/A',
            ];

            // 2. Bangun Ticker Bar dari Realtime Batch Quotes
            $tickerItems = Cache::remember('market_ticker_items_v2', 15, function () use ($currentIhsg, $mdm) {
                $items = [];

                // 1. IHSG Item
                if ($currentIhsg['close'] > 0) {
                    $items[] = [
                        'label' => 'IHSG',
                        'price' => number_format($currentIhsg['close'], 2, ',', '.'),
                        'change' => ($currentIhsg['change'] >= 0 ? '+' : '').number_format($currentIhsg['change'], 2, ',', '.'),
                        'pct' => (float) $currentIhsg['pct'],
                        'verified' => in_array($currentIhsg['data_source'], ['goapi', 'yahoo']),
                        'source' => $currentIhsg['data_source'],
                    ];
                }

                // 2. Saham Utama IDX
                $symbols = ['BBCA.JK', 'BBRI.JK', 'BMRI.JK', 'BBNI.JK', 'ASII.JK', 'TLKM.JK'];
                $batchQuotes = $mdm->getBatchQuotes($symbols);

                foreach ($symbols as $fullSym) {
                    $sym = preg_replace('/\.JK$/i', '', $fullSym);
                    $quote = $batchQuotes[$fullSym]['data'] ?? null;
                    $src = $batchQuotes[$fullSym]['source'] ?? 'none';

                    if ($quote && ! empty($quote['price']) && $quote['price'] > 0) {
                        $price = (float) $quote['price'];
                        $change = (float) ($quote['change'] ?? 0);
                        $pct = (float) ($quote['pct'] ?? 0);

                        $items[] = [
                            'label' => $sym,
                            'price' => number_format($price, 0, ',', '.'),
                            'change' => ($change >= 0 ? '+' : '').number_format($change, 0, ',', '.'),
                            'pct' => $pct,
                            'verified' => in_array($src, ['goapi', 'yahoo']),
                            'source' => $src,
                        ];
                    }
                }

                // 3. Kurs USD/IDR dari Yahoo
                $usdQuote = $mdm->getQuote('USDIDR=X');
                if (! empty($usdQuote['data']['price']) && $usdQuote['data']['price'] > 0) {
                    $items[] = [
                        'label' => 'USD/IDR',
                        'price' => number_format((float) $usdQuote['data']['price'], 0, ',', '.'),
                        'change' => '',
                        'pct' => (float) ($usdQuote['data']['pct'] ?? 0),
                        'verified' => true,
                        'source' => $usdQuote['source'],
                    ];
                }

                return $items;
            });

            $asOfDisplay = Carbon::now('Asia/Jakarta')->format('d M Y H:i:s').' WIB';

            $view->with([
                'marketConfig' => config('market'),
                'ihsg' => $currentIhsg,
                'marketTicker' => $tickerItems,
                'marketOpen' => $isMarketOpen,
                'marketStatus' => $marketStatus,
                'marketAsOf' => $asOfDisplay,
                'totalActiveStocks' => Cache::remember(
                    'total_active_stocks', 300, fn () => Stock::where('is_active', true)->count()
                ),
            ]);
        });
    }
}
