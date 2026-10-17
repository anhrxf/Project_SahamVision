<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\BacktestResult;
use App\Services\BacktestEngine;
use Illuminate\Http\Request;

class BacktestController extends Controller
{
    protected BacktestEngine $backtestEngine;

    public function __construct(BacktestEngine $backtestEngine)
    {
        $this->backtestEngine = $backtestEngine;
    }

    public function index(Request $request)
    {
        $stocks = Stock::where('is_active', true)->orderBy('symbol')->get();

        $selectedSymbol = $request->get('symbol', 'BBCA.JK');
        $selectedStrategy = $request->get('strategy', 'CONFLUENCE_PRO');
        $selectedPeriod = (int)$request->get('period', 180);

        $selectedStock = Stock::where('symbol', $selectedSymbol)->first() ?? $stocks->first();

        // Run or fetch backtest
        $results = $this->backtestEngine->runBacktest($selectedStock, $selectedStrategy, $selectedPeriod);

        return view('backtest.index', compact(
            'stocks',
            'selectedStock',
            'selectedStrategy',
            'selectedPeriod',
            'results'
        ));
    }
}
