<?php

namespace App\Providers;

use App\Models\Stock;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Bagikan data pasar dari config ke SEMUA view
        View::composer('*', function (\Illuminate\View\View $view) {
            $view->with([
                'marketConfig'      => config('market'),
                'ihsg'              => config('market.ihsg'),
                'marketTicker'      => config('market.ticker'),
                'marketOpen'        => config('market.market_open', false),
                'marketAsOf'        => config('market.session', ''),
                'totalActiveStocks' => \Illuminate\Support\Facades\Cache::remember(
                    'total_active_stocks', 300, fn () => Stock::where('is_active', true)->count()
                ),
            ]);
        });
    }
}
