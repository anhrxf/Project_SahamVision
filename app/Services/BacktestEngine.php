<?php

namespace App\Services;

use App\Models\Stock;

class BacktestEngine
{
    protected TechnicalAnalysisService $ta;

    public function __construct(TechnicalAnalysisService $ta)
    {
        $this->ta = $ta;
    }

    /**
     * Run backtest simulation over historical candles for a specific stock and strategy
     */
    public function runBacktest(Stock $stock, string $strategy = 'CONFLUENCE_PRO', int $periodDays = 180): array
    {
        $candles = $stock->historicalPrices()
            ->orderBy('date', 'asc')
            ->take($periodDays)
            ->get()
            ->map(function ($p) {
                return [
                    'date' => $p->date->format('Y-m-d'),
                    'open' => (float) $p->open,
                    'high' => (float) $p->high,
                    'low' => (float) $p->low,
                    'close' => (float) $p->close,
                    'volume' => (int) $p->volume,
                ];
            })->toArray();

        $count = count($candles);
        if ($count < 30) {
            return $this->insufficientDataResult($count);
        }

        $closes = array_column($candles, 'close');
        $rsi = $this->ta->calculateRSI($closes, 14);
        $ema20 = $this->ta->calculateEMA($closes, 20);
        $ema50 = $this->ta->calculateEMA($closes, 50);
        $atr = $this->ta->calculateATR($candles, 14);

        $trades = [];
        $activeTrade = null;
        $balance = 100000000; // Rp 100 Juta Initial Capital
        $equityCurve = [];
        $peakBalance = $balance;
        $maxDrawdown = 0;

        // Iterate through candles after warm-up
        for ($i = 25; $i < $count; $i++) {
            $curr = $candles[$i];
            $prev = $candles[$i - 1];
            $currClose = $curr['close'];
            $currAtr = $atr['atr_series'][$i] ?? ($currClose * 0.02);

            // 1. Manage Active Trade
            if ($activeTrade !== null) {
                $hitTP = false;
                $hitSL = false;
                $exitPrice = $currClose;
                $exitReason = '';

                if ($activeTrade['type'] === 'BUY') {
                    if ($curr['high'] >= $activeTrade['tp']) {
                        $hitTP = true;
                        $exitPrice = $activeTrade['tp'];
                        $exitReason = 'Take Profit Target Reached';
                    } elseif ($curr['low'] <= $activeTrade['sl']) {
                        $hitSL = true;
                        $exitPrice = $activeTrade['sl'];
                        $exitReason = 'Stop Loss Invalidation Hit';
                    }
                }

                if ($hitTP || $hitSL || $i === $count - 1) {
                    if (! $hitTP && ! $hitSL) {
                        $exitReason = 'End of Backtest Period';
                    }

                    $pnlPercent = (($exitPrice - $activeTrade['entry']) / $activeTrade['entry']) * 100;
                    $tradeProfit = $activeTrade['position_size'] * ($pnlPercent / 100);
                    $balance += $tradeProfit;

                    $peakBalance = max($peakBalance, $balance);
                    $dd = (($peakBalance - $balance) / $peakBalance) * 100;
                    $maxDrawdown = max($maxDrawdown, $dd);

                    $trades[] = [
                        'entry_date' => $activeTrade['entry_date'],
                        'exit_date' => $curr['date'],
                        'type' => $activeTrade['type'],
                        'entry_price' => $activeTrade['entry'],
                        'exit_price' => $exitPrice,
                        'pnl_percent' => round($pnlPercent, 2),
                        'profit_nominal' => round($tradeProfit, 0),
                        'is_win' => $pnlPercent > 0,
                        'reason' => $exitReason,
                    ];

                    $activeTrade = null;
                }
            }

            // 2. Strategy Signal Detection (If no open trade)
            if ($activeTrade === null && $i < $count - 2) {
                $signal = false;

                if ($strategy === 'CONFLUENCE_PRO') {
                    // Trend filter + RSI oversold rebound / breakout
                    $trendBullish = $currClose > $ema50[$i] && $ema20[$i] > $ema50[$i];
                    $rsiRebound = $rsi[$i] > 45 && ($rsi[$i - 1] ?? 50) <= 45;
                    $volumeConfirm = $curr['volume'] > ($candles[$i - 1]['volume'] * 1.15);

                    if ($trendBullish && ($rsiRebound || $volumeConfirm)) {
                        $signal = true;
                    }
                } elseif ($strategy === 'EMA_GOLDEN_CROSS') {
                    if ($ema20[$i] > $ema50[$i] && ($ema20[$i - 1] ?? 0) <= ($ema50[$i - 1] ?? 0)) {
                        $signal = true;
                    }
                } elseif ($strategy === 'RSI_OVERSOLD') {
                    if ($rsi[$i] > 30 && ($rsi[$i - 1] ?? 30) <= 30) {
                        $signal = true;
                    }
                }

                if ($signal) {
                    $entry = $currClose;
                    $slDist = max($currAtr * 1.5, $entry * 0.025);
                    $sl = round($entry - $slDist, 2);
                    $tp = round($entry + ($slDist * 2.2), 2); // 1:2.2 RRR

                    $positionSize = $balance * 0.25; // 25% capital per trade

                    $activeTrade = [
                        'type' => 'BUY',
                        'entry' => $entry,
                        'sl' => $sl,
                        'tp' => $tp,
                        'entry_date' => $curr['date'],
                        'position_size' => $positionSize,
                    ];
                }
            }

            $equityCurve[] = [
                'date' => $curr['date'],
                'balance' => round($balance, 0),
            ];
        }

        // Metrics Computation
        $totalTrades = count($trades);
        $winningTrades = count(array_filter($trades, fn ($t) => $t['is_win']));
        $losingTrades = $totalTrades - $winningTrades;
        $winRate = $totalTrades > 0 ? round(($winningTrades / $totalTrades) * 100, 1) : 0;

        $grossProfit = array_sum(array_map(fn ($t) => max(0, $t['profit_nominal']), $trades));
        $grossLoss = abs(array_sum(array_map(fn ($t) => min(0, $t['profit_nominal']), $trades)));
        $profitFactor = $grossLoss > 0 ? round($grossProfit / $grossLoss, 2) : ($grossProfit > 0 ? 9.99 : 1.0);

        $netProfitPercent = round((($balance - 100000000) / 100000000) * 100, 2);

        return [
            'strategy_name' => $strategy,
            'period_days' => $periodDays,
            'win_rate_percent' => $winRate,
            'total_trades' => $totalTrades,
            'winning_trades' => $winningTrades,
            'losing_trades' => $losingTrades,
            'profit_factor' => $profitFactor,
            'max_drawdown_percent' => round($maxDrawdown, 2),
            'net_profit_percent' => $netProfitPercent,
            'final_balance' => $balance,
            'trades' => array_reverse($trades),
            'equity_curve' => $equityCurve,
        ];
    }

    /**
     * Kembalikan status insufficient_data — tanpa metrik palsu.
     */
    protected function insufficientDataResult(int $availableCandles): array
    {
        return [
            'status' => 'insufficient_data',
            'strategy_name' => 'CONFLUENCE_PRO',
            'period_days' => 0,
            'available_candles' => $availableCandles,
            'required_candles' => 30,
            'win_rate_percent' => 0,
            'total_trades' => 0,
            'winning_trades' => 0,
            'losing_trades' => 0,
            'profit_factor' => 0,
            'max_drawdown_percent' => 0,
            'net_profit_percent' => 0,
            'final_balance' => 0,
            'trades' => [],
            'equity_curve' => [],
        ];
    }
}
