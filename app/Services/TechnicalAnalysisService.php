<?php

namespace App\Services;

class TechnicalAnalysisService
{
    /**
     * Calculate Simple Moving Average (SMA)
     */
    public function calculateSMA(array $prices, int $period): array
    {
        $sma = [];
        $count = count($prices);

        if ($count < $period) {
            return array_fill(0, $count, end($prices) ?: 0);
        }

        for ($i = 0; $i <= $count - $period; $i++) {
            $slice = array_slice($prices, $i, $period);
            $sma[$i + $period - 1] = round(array_sum($slice) / $period, 4);
        }

        // Fill initial nulls
        for ($i = 0; $i < $period - 1; $i++) {
            $sma[$i] = $prices[$i];
        }
        ksort($sma);

        return $sma;
    }

    /**
     * Calculate Exponential Moving Average (EMA)
     */
    public function calculateEMA(array $prices, int $period): array
    {
        $count = count($prices);
        if ($count < $period) {
            return array_fill(0, $count, end($prices) ?: 0);
        }

        $multiplier = 2 / ($period + 1);
        $ema = [];

        // Seed with SMA
        $initialSlice = array_slice($prices, 0, $period);
        $currentEma = array_sum($initialSlice) / $period;

        for ($i = 0; $i < $period - 1; $i++) {
            $ema[$i] = $prices[$i];
        }
        $ema[$period - 1] = round($currentEma, 4);

        for ($i = $period; $i < $count; $i++) {
            $currentEma = (($prices[$i] - $currentEma) * $multiplier) + $currentEma;
            $ema[$i] = round($currentEma, 4);
        }

        return $ema;
    }

    /**
     * Calculate Relative Strength Index (RSI) using Wilder's Smoothing
     */
    public function calculateRSI(array $prices, int $period = 14): array
    {
        $count = count($prices);
        $rsi = array_fill(0, $count, 50.0);

        if ($count <= $period) {
            return $rsi;
        }

        $gains = [];
        $losses = [];

        for ($i = 1; $i < $count; $i++) {
            $diff = $prices[$i] - $prices[$i - 1];
            $gains[$i] = max(0, $diff);
            $losses[$i] = max(0, -$diff);
        }

        $avgGain = array_sum(array_slice($gains, 1, $period)) / $period;
        $avgLoss = array_sum(array_slice($losses, 1, $period)) / $period;

        if ($avgLoss == 0) {
            $rsi[$period] = 100.0;
        } else {
            $rs = $avgGain / $avgLoss;
            $rsi[$period] = round(100 - (100 / (1 + $rs)), 2);
        }

        for ($i = $period + 1; $i < $count; $i++) {
            $avgGain = (($avgGain * ($period - 1)) + $gains[$i]) / $period;
            $avgLoss = (($avgLoss * ($period - 1)) + $losses[$i]) / $period;

            if ($avgLoss == 0) {
                $rsi[$i] = 100.0;
            } else {
                $rs = $avgGain / $avgLoss;
                $rsi[$i] = round(100 - (100 / (1 + $rs)), 2);
            }
        }

        return $rsi;
    }

    /**
     * Calculate MACD (Moving Average Convergence Divergence)
     */
    public function calculateMACD(array $prices, int $fast = 12, int $slow = 26, int $signal = 9): array
    {
        $emaFast = $this->calculateEMA($prices, $fast);
        $emaSlow = $this->calculateEMA($prices, $slow);

        $macdLine = [];
        $count = count($prices);
        for ($i = 0; $i < $count; $i++) {
            $macdLine[$i] = round(($emaFast[$i] ?? 0) - ($emaSlow[$i] ?? 0), 4);
        }

        $signalLine = $this->calculateEMA($macdLine, $signal);
        $histogram = [];

        for ($i = 0; $i < $count; $i++) {
            $histogram[$i] = round($macdLine[$i] - ($signalLine[$i] ?? 0), 4);
        }

        return [
            'macd' => $macdLine,
            'signal' => $signalLine,
            'histogram' => $histogram,
            'current_macd' => end($macdLine),
            'current_signal' => end($signalLine),
            'current_histogram' => end($histogram),
            'is_bullish_cross' => (end($histogram) > 0 && ($histogram[$count - 2] ?? 0) <= 0),
            'is_bearish_cross' => (end($histogram) < 0 && ($histogram[$count - 2] ?? 0) >= 0),
        ];
    }

    /**
     * Calculate Bollinger Bands (20, 2)
     */
    public function calculateBollingerBands(array $prices, int $period = 20, float $stdDevMultiplier = 2.0): array
    {
        $count = count($prices);
        $sma = $this->calculateSMA($prices, $period);

        $upper = [];
        $lower = [];
        $bandwidth = [];

        for ($i = 0; $i < $count; $i++) {
            if ($i < $period - 1) {
                $upper[$i] = $prices[$i];
                $lower[$i] = $prices[$i];
                $bandwidth[$i] = 0;

                continue;
            }

            $slice = array_slice($prices, $i - $period + 1, $period);
            $mean = $sma[$i];
            $variance = 0.0;
            foreach ($slice as $val) {
                $variance += pow($val - $mean, 2);
            }
            $stdDev = sqrt($variance / $period);

            $up = $mean + ($stdDevMultiplier * $stdDev);
            $down = $mean - ($stdDevMultiplier * $stdDev);

            $upper[$i] = round($up, 4);
            $lower[$i] = round($down, 4);
            $bandwidth[$i] = ($mean > 0) ? round((($up - $down) / $mean) * 100, 2) : 0;
        }

        $currentPrice = end($prices);
        $currentUpper = end($upper);
        $currentLower = end($lower);
        $currentMiddle = end($sma);
        $currentBw = end($bandwidth);

        // Squeeze detection: bandwidth in lowest 20% of past 50 bars
        $recentBw = array_slice($bandwidth, -50);
        $minBw = ! empty($recentBw) ? min($recentBw) : 0;
        $isSqueeze = ($minBw > 0 && $currentBw <= $minBw * 1.15);

        return [
            'upper' => $upper,
            'middle' => $sma,
            'lower' => $lower,
            'bandwidth' => $bandwidth,
            'current_upper' => $currentUpper,
            'current_middle' => $currentMiddle,
            'current_lower' => $currentLower,
            'current_bandwidth' => $currentBw,
            'is_squeeze' => $isSqueeze,
            'is_touching_lower' => ($currentPrice <= $currentLower * 1.01),
            'is_touching_upper' => ($currentPrice >= $currentUpper * 0.99),
        ];
    }

    /**
     * Calculate Average True Range (ATR 14) for Dynamic Stop Loss / Target
     */
    public function calculateATR(array $candles, int $period = 14): array
    {
        $count = count($candles);
        if ($count < 2) {
            return ['atr_series' => [], 'current_atr' => 1.0];
        }

        $tr = [0];
        for ($i = 1; $i < $count; $i++) {
            $high = $candles[$i]['high'];
            $low = $candles[$i]['low'];
            $prevClose = $candles[$i - 1]['close'];

            $tr1 = $high - $low;
            $tr2 = abs($high - $prevClose);
            $tr3 = abs($low - $prevClose);

            $tr[$i] = max($tr1, $tr2, $tr3);
        }

        $atr = [];
        $initialSlice = array_slice($tr, 1, $period);
        $currAtr = array_sum($initialSlice) / $period;

        for ($i = 0; $i < $period; $i++) {
            $atr[$i] = $currAtr;
        }
        $atr[$period] = round($currAtr, 4);

        for ($i = $period + 1; $i < $count; $i++) {
            $currAtr = (($currAtr * ($period - 1)) + $tr[$i]) / $period;
            $atr[$i] = round($currAtr, 4);
        }

        return [
            'atr_series' => $atr,
            'current_atr' => end($atr),
        ];
    }

    /**
     * Calculate Stochastic Oscillator (14, 3, 3)
     */
    public function calculateStochastic(array $candles, int $periodK = 14, int $periodD = 3): array
    {
        $count = count($candles);
        $fastK = [];

        for ($i = 0; $i < $count; $i++) {
            if ($i < $periodK - 1) {
                $fastK[$i] = 50.0;

                continue;
            }

            $slice = array_slice($candles, $i - $periodK + 1, $periodK);
            $highs = array_column($slice, 'high');
            $lows = array_column($slice, 'low');
            $maxHigh = max($highs);
            $minLow = min($lows);
            $currClose = $candles[$i]['close'];

            if ($maxHigh - $minLow == 0) {
                $fastK[$i] = 50.0;
            } else {
                $fastK[$i] = round((($currClose - $minLow) / ($maxHigh - $minLow)) * 100, 2);
            }
        }

        $smoothK = $this->calculateSMA($fastK, 3);
        $smoothD = $this->calculateSMA($smoothK, $periodD);

        $currK = end($smoothK);
        $currD = end($smoothD);
        $prevK = $smoothK[$count - 2] ?? 50;
        $prevD = $smoothD[$count - 2] ?? 50;

        return [
            'k' => $smoothK,
            'd' => $smoothD,
            'current_k' => $currK,
            'current_d' => $currD,
            'is_oversold' => ($currK < 20 && $currD < 20),
            'is_overbought' => ($currK > 80 && $currD > 80),
            'is_bullish_cross' => ($currK > $currD && $prevK <= $prevD),
            'is_bearish_cross' => ($currK < $currD && $prevK >= $prevD),
        ];
    }

    /**
     * Calculate Fibonacci Retracement Levels
     */
    public function calculateFibonacciLevels(float $high, float $low, string $trend = 'UP'): array
    {
        $diff = $high - $low;

        if ($trend === 'UP') {
            return [
                'level_0' => round($high, 2),
                'level_236' => round($high - (0.236 * $diff), 2),
                'level_382' => round($high - (0.382 * $diff), 2),
                'level_500' => round($high - (0.500 * $diff), 2),
                'level_618' => round($high - (0.618 * $diff), 2), // Golden Pocket
                'level_786' => round($high - (0.786 * $diff), 2),
                'level_100' => round($low, 2),
            ];
        } else {
            return [
                'level_0' => round($low, 2),
                'level_236' => round($low + (0.236 * $diff), 2),
                'level_382' => round($low + (0.382 * $diff), 2),
                'level_500' => round($low + (0.500 * $diff), 2),
                'level_618' => round($low + (0.618 * $diff), 2),
                'level_786' => round($low + (0.786 * $diff), 2),
                'level_100' => round($high, 2),
            ];
        }
    }

    /**
     * Calculate Dynamic Pivot Points (Classic, Camarilla)
     */
    public function calculatePivotPoints(float $high, float $low, float $close): array
    {
        // Classic Pivot
        $pivot = ($high + $low + $close) / 3;
        $r1 = (2 * $pivot) - $low;
        $s1 = (2 * $pivot) - $high;
        $r2 = $pivot + ($high - $low);
        $s2 = $pivot - ($high - $low);
        $r3 = $high + (2 * ($pivot - $low));
        $s3 = $low - (2 * ($high - $pivot));

        // Camarilla Pivot (High Accuracy Intraday/Swing)
        $diff = $high - $low;
        $camR4 = $close + ($diff * 1.1 / 2);
        $camR3 = $close + ($diff * 1.1 / 4);
        $camS3 = $close - ($diff * 1.1 / 4);
        $camS4 = $close - ($diff * 1.1 / 2);

        return [
            'classic' => [
                'pivot' => round($pivot, 2),
                'r1' => round($r1, 2),
                'r2' => round($r2, 2),
                'r3' => round($r3, 2),
                's1' => round($s1, 2),
                's2' => round($s2, 2),
                's3' => round($s3, 2),
            ],
            'camarilla' => [
                'r4' => round($camR4, 2),
                'r3' => round($camR3, 2),
                's3' => round($camS3, 2),
                's4' => round($camS4, 2),
            ],
        ];
    }

    /**
     * Detect Candlestick Patterns
     */
    public function detectCandlestickPatterns(array $candles): array
    {
        $count = count($candles);
        if ($count < 3) {
            return [];
        }

        $curr = $candles[$count - 1];
        $prev = $candles[$count - 2];
        $prev2 = $candles[$count - 3];

        $patterns = [];

        $currBody = abs($curr['close'] - $curr['open']);
        $currRange = $curr['high'] - $curr['low'];
        $currIsGreen = $curr['close'] >= $curr['open'];

        $prevBody = abs($prev['close'] - $prev['open']);
        $prevIsGreen = $prev['close'] >= $prev['open'];

        // Hammer / Pinbar (Bullish Reversal)
        $lowerShadow = min($curr['open'], $curr['close']) - $curr['low'];
        $upperShadow = $curr['high'] - max($curr['open'], $curr['close']);
        if ($currRange > 0 && ($lowerShadow >= 2 * $currBody) && ($upperShadow <= 0.2 * $currRange)) {
            $patterns[] = [
                'name' => 'Hammer / Bullish Pinbar',
                'sentiment' => 'BULLISH',
                'description' => 'Penolakan harga turun yang kuat di area support, indikasi pembalikan arah naik.',
                'weight' => 20,
            ];
        }

        // Shooting Star / Inverted Hammer (Bearish Reversal)
        if ($currRange > 0 && ($upperShadow >= 2 * $currBody) && ($lowerShadow <= 0.2 * $currRange)) {
            $patterns[] = [
                'name' => 'Shooting Star / Bearish Pinbar',
                'sentiment' => 'BEARISH',
                'description' => 'Penolakan harga naik di resistance, indikasi pembalikan arah turun.',
                'weight' => 20,
            ];
        }

        // Bullish Engulfing
        if (! $prevIsGreen && $currIsGreen && ($curr['open'] <= $prev['close']) && ($curr['close'] > $prev['open'])) {
            $patterns[] = [
                'name' => 'Bullish Engulfing',
                'sentiment' => 'BULLISH',
                'description' => 'Candle hijau menelan candle merah sebelumnya, konfirmasi dominasi buyer.',
                'weight' => 25,
            ];
        }

        // Bearish Engulfing
        if ($prevIsGreen && ! $currIsGreen && ($curr['open'] >= $prev['close']) && ($curr['close'] < $prev['open'])) {
            $patterns[] = [
                'name' => 'Bearish Engulfing',
                'sentiment' => 'BEARISH',
                'description' => 'Candle merah menelan candle hijau sebelumnya, konfirmasi dominasi seller.',
                'weight' => 25,
            ];
        }

        // Morning Star (3 Candle Bullish Reversal)
        $prev2IsRed = $prev2['close'] < $prev2['open'];
        if ($prev2IsRed && $prevBody < ($prev2['high'] - $prev2['low']) * 0.4 && $currIsGreen && $curr['close'] > ($prev2['open'] + $prev2['close']) / 2) {
            $patterns[] = [
                'name' => 'Morning Star',
                'sentiment' => 'BULLISH',
                'description' => 'Formasi bintang fajar 3 candle, sinyal pembalikan tren bullish terkuat.',
                'weight' => 30,
            ];
        }

        return $patterns;
    }

    /**
     * Detect RSI Divergence (Bullish / Bearish)
     */
    public function detectDivergence(array $candles, array $rsiSeries): array
    {
        $count = count($candles);
        if ($count < 30) {
            return [];
        }

        $divergences = [];

        // Check recent 20 bars for Bullish Divergence (Price Lower Low, RSI Higher Low)
        $recentCandles = array_slice($candles, -20);
        $recentRsi = array_slice($rsiSeries, -20);

        $currPrice = end($recentCandles)['close'];
        $currRsi = end($recentRsi);

        $minPrice = $currPrice;
        $minPriceIdx = 19;
        for ($i = 0; $i < 15; $i++) {
            if ($recentCandles[$i]['low'] < $minPrice) {
                $minPrice = $recentCandles[$i]['low'];
                $minPriceIdx = $i;
            }
        }

        if ($currPrice <= $minPrice * 1.02 && $currRsi > ($recentRsi[$minPriceIdx] ?? 50) + 4) {
            $divergences[] = [
                'type' => 'BULLISH DIVERGENCE',
                'sentiment' => 'STRONG_BULLISH',
                'description' => 'Harga membuat lower low/double bottom namun indikator RSI membuat higher low. Sinyal pembalikan naik akurasi 85%+!',
                'weight' => 30,
            ];
        }

        // Bearish Divergence (Price Higher High, RSI Lower High)
        $maxPrice = $currPrice;
        $maxPriceIdx = 19;
        for ($i = 0; $i < 15; $i++) {
            if ($recentCandles[$i]['high'] > $maxPrice) {
                $maxPrice = $recentCandles[$i]['high'];
                $maxPriceIdx = $i;
            }
        }

        if ($currPrice >= $maxPrice * 0.98 && $currRsi < ($recentRsi[$maxPriceIdx] ?? 50) - 4) {
            $divergences[] = [
                'type' => 'BEARISH DIVERGENCE',
                'sentiment' => 'STRONG_BEARISH',
                'description' => 'Harga naik membentuk higher high namun kekuatan momentum RSI melemah (lower high). Waspada potensi koreksi tajam.',
                'weight' => 30,
            ];
        }

        return $divergences;
    }
}
