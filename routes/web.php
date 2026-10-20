<?php

use App\Http\Controllers\Api\LiveMarketController;
use App\Http\Controllers\Api\StockApiController;
use App\Http\Controllers\BacktestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ForexController;
use App\Http\Controllers\PaperTradingController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ScreenerController;
use App\Http\Controllers\SignalController;
use App\Http\Controllers\StockAnalysisController;
use Illuminate\Support\Facades\Route;

// Web UI Routes
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/stocks/{symbol}', [StockAnalysisController::class, 'show'])->name('stocks.show');
Route::get('/forex', [ForexController::class, 'index'])->name('forex.index');
Route::get('/forex/signals', [SignalController::class, 'forexSignals'])->name('signals.forex');
Route::get('/forex/{slug}', [ForexController::class, 'show'])->name('forex.show')->where('slug', '.*');
Route::get('/signals', [SignalController::class, 'index'])->name('signals.index');
Route::get('/screener', [ScreenerController::class, 'index'])->name('screener.index');

// Portfolio Terminal & Analytics (UI 7)
Route::get('/portfolio', [PortfolioController::class, 'index'])->name('portfolio.index');

// Paper Trading
Route::get('/paper-trading', [PaperTradingController::class, 'index'])->name('paper-trading.index');
Route::post('/paper-trading', [PaperTradingController::class, 'store'])->name('paper-trading.store');
Route::post('/paper-trading/{id}/close', [PaperTradingController::class, 'closeTrade'])->name('paper-trading.close');
Route::post('/paper-trading/reset', [PaperTradingController::class, 'reset'])->name('paper-trading.reset');

// Strategy Backtester
Route::get('/backtest', [BacktestController::class, 'index'])->name('backtest.index');

// Public REST API v1
Route::prefix('api/v1')->group(function () {
    Route::get('/overview', [StockApiController::class, 'overview']);
    Route::get('/stocks', [StockApiController::class, 'stocks']);
    Route::get('/stocks/{symbol}', [StockApiController::class, 'show']);
    Route::get('/signals', [StockApiController::class, 'signals']);

    // Live Real-Time Feeds
    Route::get('/live-quotes', [LiveMarketController::class, 'quotes']);
    Route::get('/quotes', [LiveMarketController::class, 'quotes']);
    Route::get('/sparklines', [LiveMarketController::class, 'sparklines']);
    Route::get('/market-movers', [LiveMarketController::class, 'marketMovers']);
    Route::get('/orderbook/{symbol}', [LiveMarketController::class, 'orderbook']);
    Route::get('/running-trades', [LiveMarketController::class, 'runningTrades']);
    Route::get('/market-breadth', [LiveMarketController::class, 'marketBreadth']);

    // Pencarian emiten
    Route::get('/search', [LiveMarketController::class, 'search']);

    // Quote live satu saham dari Twelve Data (fallback ke DB)
    Route::get('/quote/{symbol}', [LiveMarketController::class, 'liveQuote']);

    // Candle OHLCV
    Route::get('/candles', [LiveMarketController::class, 'candles']);
    Route::get('/candles/{symbol}', [LiveMarketController::class, 'candles']);
});
