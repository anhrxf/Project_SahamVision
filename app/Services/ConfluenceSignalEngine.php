<?php

namespace App\Services;

use App\Models\Stock;

class ConfluenceSignalEngine
{
    protected TechnicalAnalysisService $ta;

    public function __construct(TechnicalAnalysisService $ta)
    {
        $this->ta = $ta;
    }

    /**
     * Analyze a stock across all historical candles and produce high-accuracy Confluence Signal
     */
    public function analyze(Stock $stock, array $candles = []): array
    {
        // Saham di papan Pemantauan Khusus (suspended/FCA) atau non-aktif tidak boleh mendapat sinyal BUY
        if ($stock->category === 'idx' && $stock->isSuspended()) {
            return $this->suspendedSignal($stock);
        }

        // Deteksi saham yang sedang disuspend sementara oleh bursa (volume null/0 pada hari perdagangan terakhir)
        if ($stock->category === 'idx' && $this->isTemporarilySuspended($stock)) {
            return $this->temporarySuspendedSignal($stock);
        }

        if (empty($candles)) {
            try {
                $candlesEnvelope = app(MarketDataManager::class)->getCandles($stock->symbol, '1D');
                if (! empty($candlesEnvelope['data']) && count($candlesEnvelope['data']) >= 20) {
                    $candles = $candlesEnvelope['data'];
                }
            } catch (\Throwable $e) {
                // Keep fallback
            }

            if (empty($candles)) {
                $candles = $stock->historicalPrices()->orderBy('date', 'asc')->get()->map(function ($p) {
                    return [
                        'date' => $p->date->format('Y-m-d'),
                        'time' => $p->date->format('Y-m-d'),
                        'open' => (float) $p->open,
                        'high' => (float) $p->high,
                        'low' => (float) $p->low,
                        'close' => (float) $p->close,
                        'volume' => (int) $p->volume,
                    ];
                })->toArray();
            }
        }

        if (count($candles) < 30) {
            try {
                $fetched = app(StockDataService::class)->getCandlesForApi($stock, '1D');
                if (count($fetched) >= 30) {
                    $candles = $fetched;
                }
            } catch (\Throwable $e) {
                // Keep existing candles
            }
        }

        $barCount = count($candles);

        if ($barCount < 30) {
            return $this->fallbackSignal($stock, $barCount);
        }

        // Pastikan candle terakhir tersinkronisasi presisi dengan harga real-time stock saat ini
        if ($stock->current_price > 0) {
            $realPrice = (float) $stock->current_price;
            $lastIdx = count($candles) - 1;
            if ($lastIdx >= 0) {
                $lastDate = $candles[$lastIdx]['date'] ?? $candles[$lastIdx]['time'] ?? null;
                $todayDate = now('Asia/Jakarta')->format('Y-m-d');
                if ($lastDate && substr((string) $lastDate, 0, 10) < $todayDate) {
                    $candles[] = [
                        'date' => $todayDate,
                        'time' => $todayDate,
                        'open' => (float) ($stock->previous_close ?: $realPrice),
                        'high' => max((float) ($stock->day_high ?: $realPrice), $realPrice),
                        'low' => min((float) ($stock->day_low ?: $realPrice), $realPrice),
                        'close' => $realPrice,
                        'volume' => (int) ($stock->volume ?: 1000),
                    ];
                } else {
                    $candles[$lastIdx]['close'] = $realPrice;
                    $candles[$lastIdx]['high'] = max((float) ($candles[$lastIdx]['high'] ?? $realPrice), $realPrice);
                    $candles[$lastIdx]['low'] = min((float) ($candles[$lastIdx]['low'] ?? $realPrice), $realPrice);
                }
            }
        }

        $closes = array_column($candles, 'close');
        $highs = array_column($candles, 'high');
        $lows = array_column($candles, 'low');
        $volumes = array_column($candles, 'volume');
        $currentPrice = $stock->current_price > 0 ? (float) $stock->current_price : (float) end($closes);

        // 1. Moving Averages
        $ema20 = $this->ta->calculateEMA($closes, 20);
        $ema50 = $this->ta->calculateEMA($closes, 50);
        $ema200 = $this->ta->calculateEMA($closes, min(200, count($closes)));

        $currEma20 = end($ema20);
        $currEma50 = end($ema50);
        $currEma200 = end($ema200);

        // 2. Momentum Indicators
        $rsiSeries = $this->ta->calculateRSI($closes, 14);
        $currRsi = end($rsiSeries);

        $macd = $this->ta->calculateMACD($closes, 12, 26, 9);
        $stoch = $this->ta->calculateStochastic($candles, 14, 3);

        // 3. Volatility & Bands
        $bb = $this->ta->calculateBollingerBands($closes, 20, 2.0);
        $atr = $this->ta->calculateATR($candles, 14);
        $currAtr = $atr['current_atr'] > 0 ? $atr['current_atr'] : max(1.0, $currentPrice * 0.02);

        // 4. Price Action & Patterns
        $patterns = $this->ta->detectCandlestickPatterns($candles);
        $divergences = $this->ta->detectDivergence($candles, $rsiSeries);

        // 5. Fibonacci & Pivots
        $recentHigh = max(array_slice($highs, -30));
        $recentLow = min(array_slice($lows, -30));
        $fibLevels = $this->ta->calculateFibonacciLevels($recentHigh, $recentLow, 'UP');
        $pivotPoints = $this->ta->calculatePivotPoints($recentHigh, $recentLow, $currentPrice);

        // 6. Volume & Big Money (Bandarmologi)
        $avgVol20 = array_sum(array_slice($volumes, -20)) / 20;
        $currVol = end($volumes);
        $relativeVol = $avgVol20 > 0 ? round($currVol / $avgVol20, 2) : 1.0;
        $foreignFlow = $stock->foreign_net_flow; // IDR or score

        // -------------------------------------------------------------
        // CONFLUENCE SCORING SYSTEM (Total: 100 Points)
        // -------------------------------------------------------------
        $bullishPoints = 0;
        $bearishPoints = 0;
        $factors = [];

        // Check patterns & divergences first to inform momentum interpretation
        $hasBullishReversal = ! empty(array_filter($patterns, fn ($p) => ($p['sentiment'] ?? '') === 'BULLISH'));
        $hasBullishDivergence = ! empty(array_filter($divergences, fn ($d) => ($d['sentiment'] ?? '') === 'STRONG_BULLISH'));
        $hasBearishDivergence = ! empty(array_filter($divergences, fn ($d) => ($d['sentiment'] ?? '') === 'STRONG_BEARISH'));
        $isPrimaryUptrend = ($currEma200 > 0 && $currentPrice > $currEma200 && $currEma50 > $currEma200);
        $isPrimaryDowntrend = ($currEma200 > 0 && $currentPrice < $currEma200 && $currEma50 < $currEma200);

        // Factor 1: Trend Alignment (Max 30 pts)
        if ($isPrimaryUptrend) {
            $bullishPoints += 15;
            $factors[] = [
                'name' => 'Golden Trend (Price > EMA 200 & EMA 50 > EMA 200)',
                'category' => 'Trend',
                'impact' => 'BULLISH',
                'badge' => '+15 Pts',
                'detail' => 'Tren mayoritas institusional berada dalam fase uptrend yang sehat.',
            ];
        } elseif ($isPrimaryDowntrend) {
            $bearishPoints += 18;
            $factors[] = [
                'name' => 'Death Trend (Price < EMA 200 & EMA 50 < EMA 200)',
                'category' => 'Trend',
                'impact' => 'BEARISH',
                'badge' => '+18 Pts',
                'detail' => 'Tekanan jual jangka panjang mendominasi di bawah EMA 200.',
            ];
        }

        if ($currentPrice > $currEma20 && $currEma20 > $currEma50) {
            $bullishPoints += 10;
            $factors[] = [
                'name' => 'Short-Term Momentum (Price > EMA 20 > EMA 50)',
                'category' => 'Trend',
                'impact' => 'BULLISH',
                'badge' => '+10 Pts',
                'detail' => 'Momentum akselerasi jangka pendek sangat agresif.',
            ];
        } elseif ($currentPrice < $currEma20 && $currEma20 < $currEma50) {
            $bearishPoints += 12;
            $factors[] = [
                'name' => 'Short-Term Weakness (Price < EMA 20 < EMA 50)',
                'category' => 'Trend',
                'impact' => 'BEARISH',
                'badge' => '+12 Pts',
                'detail' => 'Momentum harga melemah di bawah EMA pendek (fase distribusi/penurunan).',
            ];
        }

        // Additional trend confirmation: Price relative to EMA 50
        if ($currentPrice < $currEma50) {
            $bearishPoints += 8;
            $factors[] = [
                'name' => 'Price below EMA 50 (Intermediate Downtrend)',
                'category' => 'Trend',
                'impact' => 'BEARISH',
                'badge' => '+8 Pts',
                'detail' => 'Harga berada di bawah rata-rata pergerakan 50 hari.',
            ];
        } elseif ($currentPrice > $currEma50) {
            $bullishPoints += 8;
            $factors[] = [
                'name' => 'Price above EMA 50 (Intermediate Uptrend)',
                'category' => 'Trend',
                'impact' => 'BULLISH',
                'badge' => '+8 Pts',
                'detail' => 'Harga bertahan kokoh di atas rata-rata pergerakan 50 hari.',
            ];
        }

        // Factor 2: Momentum & Cycle (Max 25 pts)
        if ($currRsi >= 45 && $currRsi <= 65 && $macd['current_histogram'] > 0) {
            $bullishPoints += 10;
            $factors[] = [
                'name' => 'RSI Bullish Zone (45-65) & MACD Expansion',
                'category' => 'Momentum',
                'impact' => 'BULLISH',
                'badge' => '+10 Pts',
                'detail' => 'RSI berada di zona ekspansi sehat dan MACD histogram bertumbuh positif.',
            ];
        } elseif ($currRsi <= 35) {
            // Oversold is ONLY bullish if there is a reversal confirmation or pullback in uptrend
            if ($hasBullishDivergence || $hasBullishReversal || $isPrimaryUptrend) {
                $bullishPoints += 10;
                $factors[] = [
                    'name' => 'RSI Oversold Rebound Confirmation (<35)',
                    'category' => 'Momentum',
                    'impact' => 'BULLISH',
                    'badge' => '+10 Pts',
                    'detail' => 'Kondisi jenuh jual (oversold) terkonfirmasi oleh pola pembalikan arah / divergensi.',
                ];
            } else {
                // In strong downtrend without reversal pattern, oversold is severe bearish momentum (falling knife)
                $bearishPoints += 12;
                $factors[] = [
                    'name' => 'RSI Oversold Breakdown (<35)',
                    'category' => 'Momentum',
                    'impact' => 'BEARISH',
                    'badge' => '+12 Pts',
                    'detail' => 'Tekanan jual sangat masif tanpa adanya pola pembalikan arah (risiko falling knife).',
                ];
            }
        } elseif ($currRsi >= 75) {
            $bearishPoints += 12;
            $factors[] = [
                'name' => 'RSI Overbought Extreme (>75)',
                'category' => 'Momentum',
                'impact' => 'BEARISH',
                'badge' => '+12 Pts',
                'detail' => 'Harga berada di area jenuh beli, risiko pullback atau profit taking tinggi.',
            ];
        }

        if ($macd['is_bullish_cross']) {
            $bullishPoints += 8;
            $factors[] = [
                'name' => 'MACD Bullish Crossover',
                'category' => 'Momentum',
                'impact' => 'BULLISH',
                'badge' => '+8 Pts',
                'detail' => 'MACD Line memotong Signal Line ke atas (konfirmasi akselerasi momentum).',
            ];
        } elseif ($macd['is_bearish_cross']) {
            $bearishPoints += 8;
            $factors[] = [
                'name' => 'MACD Bearish Crossover',
                'category' => 'Momentum',
                'impact' => 'BEARISH',
                'badge' => '+8 Pts',
                'detail' => 'MACD Line memotong ke bawah, sinyal distribusi momentum.',
            ];
        }

        if ($stoch['is_oversold'] && $stoch['is_bullish_cross']) {
            if ($hasBullishDivergence || $hasBullishReversal || $isPrimaryUptrend || $currentPrice > $currEma50) {
                $bullishPoints += 5;
                $factors[] = [
                    'name' => 'Stochastic Oversold Golden Cross (%K > %D)',
                    'category' => 'Momentum',
                    'impact' => 'BULLISH',
                    'badge' => '+5 Pts',
                    'detail' => 'Siklus oscilator mengkonfirmasi titik waktu entry optimal saat pantulan.',
                ];
            }
        }

        // Factor 3: Volume & Bandarmologi (Max 25 pts)
        if ($relativeVol >= 1.5) {
            if ($currentPrice >= ($candles[count($candles) - 1]['open'] ?? $currentPrice)) {
                $bullishPoints += 12;
                $factors[] = [
                    'name' => "Volume Spike Breakout ({$relativeVol}x Rata-rata)",
                    'category' => 'Volume & Big Money',
                    'impact' => 'BULLISH',
                    'badge' => '+12 Pts',
                    'detail' => 'Lonjakan volume signifikan mengindikasikan akumulasi institusi / smart money.',
                ];
            } else {
                $bearishPoints += 12;
                $factors[] = [
                    'name' => "High Volume Panic Sell ({$relativeVol}x Rata-rata)",
                    'category' => 'Volume & Big Money',
                    'impact' => 'BEARISH',
                    'badge' => '+12 Pts',
                    'detail' => 'Tekanan jual volume tinggi dari pemain besar.',
                ];
            }
        }

        if ($foreignFlow > 0) {
            $bullishPoints += 10;
            $factors[] = [
                'name' => 'Bandarmologi: Foreign Net Accumulation',
                'category' => 'Bandarmologi',
                'impact' => 'BULLISH',
                'badge' => '+10 Pts',
                'detail' => 'Aliran dana asing / big money mencatatkan Net Buy bersih yang stabil.',
            ];
        } elseif ($foreignFlow < 0) {
            $bearishPoints += 10;
            $factors[] = [
                'name' => 'Bandarmologi: Foreign Net Distribution',
                'category' => 'Bandarmologi',
                'impact' => 'BEARISH',
                'badge' => '+10 Pts',
                'detail' => 'Investor asing / big money sedang melakukan distribusi keluar secara bertahap.',
            ];
        }

        // Factor 4: Volatility & Bollinger Bands (Max 15 pts)
        if ($bb['is_squeeze']) {
            $factors[] = [
                'name' => 'Bollinger Band Squeeze Alert',
                'category' => 'Volatility',
                'impact' => 'NEUTRAL',
                'badge' => 'Squeeze',
                'detail' => 'Volatilitas menyempit ke rekor terendah, bersiap untuk lonjakan tren eksplosif!',
            ];
        }

        if ($bb['is_touching_lower']) {
            if ($hasBullishDivergence || $hasBullishReversal || $isPrimaryUptrend) {
                $bullishPoints += 8;
                $factors[] = [
                    'name' => 'Bollinger Lower Band Support Rebound',
                    'category' => 'Volatility',
                    'impact' => 'BULLISH',
                    'badge' => '+8 Pts',
                    'detail' => 'Harga menyentuh batas bawah standar deviasi 2 dan mengonfirmasi pantulan.',
                ];
            } else {
                $bearishPoints += 8;
                $factors[] = [
                    'name' => 'Bollinger Lower Band Breakdown',
                    'category' => 'Volatility',
                    'impact' => 'BEARISH',
                    'badge' => '+8 Pts',
                    'detail' => 'Harga menembus pita bawah Bollinger menandakan tekanan jual yang kuat (band walking).',
                ];
            }
        } elseif ($bb['is_touching_upper']) {
            if ($currentPrice > $currEma50 && $macd['current_histogram'] > 0) {
                $bullishPoints += 6;
                $factors[] = [
                    'name' => 'Bollinger Upper Band Expansion (Breakout)',
                    'category' => 'Volatility',
                    'impact' => 'BULLISH',
                    'badge' => '+6 Pts',
                    'detail' => 'Ekspansi volatilitas menembus pita atas diiringi tren bullish yang solid.',
                ];
            } else {
                $bearishPoints += 8;
                $factors[] = [
                    'name' => 'Bollinger Upper Band Resistance Test',
                    'category' => 'Volatility',
                    'impact' => 'BEARISH',
                    'badge' => '+8 Pts',
                    'detail' => 'Harga menguji batas atas pita Bollinger, potensi tertahan resistance.',
                ];
            }
        }

        // Factor 5: Candlestick & Divergences (Max 15 pts)
        foreach ($patterns as $pattern) {
            if ($pattern['sentiment'] === 'BULLISH') {
                $bullishPoints += min(10, $pattern['weight']);
                $factors[] = [
                    'name' => $pattern['name'],
                    'category' => 'Price Action',
                    'impact' => 'BULLISH',
                    'badge' => '+'.min(10, $pattern['weight']).' Pts',
                    'detail' => $pattern['description'],
                ];
            } else {
                $bearishPoints += min(10, $pattern['weight']);
                $factors[] = [
                    'name' => $pattern['name'],
                    'category' => 'Price Action',
                    'impact' => 'BEARISH',
                    'badge' => '+'.min(10, $pattern['weight']).' Pts',
                    'detail' => $pattern['description'],
                ];
            }
        }

        foreach ($divergences as $div) {
            if ($div['sentiment'] === 'STRONG_BULLISH') {
                $bullishPoints += 15;
                $factors[] = [
                    'name' => $div['type'],
                    'category' => 'Confluence Divergence',
                    'impact' => 'STRONG_BULLISH',
                    'badge' => '+15 Pts',
                    'detail' => $div['description'],
                ];
            } elseif ($div['sentiment'] === 'STRONG_BEARISH') {
                $bearishPoints += 15;
                $factors[] = [
                    'name' => $div['type'],
                    'category' => 'Confluence Divergence',
                    'impact' => 'STRONG_BEARISH',
                    'badge' => '+15 Pts',
                    'detail' => $div['description'],
                ];
            }
        }

        // Factor 6: Intraday Momentum & Market Mover Behavior
        $dayChangePct = (float) ($stock->change_percent ?? 0);
        if ($dayChangePct >= 2.5 && $relativeVol >= 1.0) {
            $bullishPoints += 12;
            $factors[] = [
                'name' => 'Top Gainer Momentum (+'.number_format($dayChangePct, 1).'%)',
                'category' => 'Momentum',
                'impact' => 'BULLISH',
                'badge' => '+12 Pts',
                'detail' => 'Saham mengalami akselerasi beli intraday yang kuat dengan volume terkonfirmasi.',
            ];
        } elseif ($dayChangePct <= -2.5) {
            $bearishPoints += 15;
            $factors[] = [
                'name' => 'Intraday Breakdown / Top Loser ('.number_format($dayChangePct, 1).'%)',
                'category' => 'Momentum',
                'impact' => 'BEARISH',
                'badge' => '+15 Pts',
                'detail' => 'Tekanan jual intraday masif (risiko lanjutan pelemahan / ARB).',
            ];
        }

        // Determine direction and compute genuine confluence score
        $isBullish = $bullishPoints > $bearishPoints;
        $dominantPoints = $isBullish ? $bullishPoints : $bearishPoints;
        $opposingPoints = $isBullish ? $bearishPoints : $bullishPoints;
        $netMargin = max(0, $dominantPoints - $opposingPoints);
        $netScore = (int) ($dominantPoints * 0.6 + $netMargin * 0.4);
        $confidence = min(96, max(50, 50 + (int) ($netScore * 0.45)));

        // Strict Institutional Protection for IDX (long-only):
        $category = $stock->category ?? 'idx';
        $isLongOnly = config("trading.categories.{$category}", 'long_only') === 'long_only';

        if ($isLongOnly) {
            // 1. Penny stock guard (<= 50)
            if ($currentPrice <= 50) {
                $isBullish = false;
                $confidence = min($confidence, 60);
            }

            // 2. Death Trend guard (Price < EMA 200 & EMA 50 < EMA 200)
            if ($isPrimaryDowntrend) {
                $isBullish = false;
                $confidence = min($confidence, 65);
            }

            // 3. Medium-Term Downtrend guard (Price < EMA 50 & Price < EMA 20)
            // Cannot be BUY unless confirmed bottom reversal with divergence
            if ($currentPrice < $currEma50 && $currentPrice < $currEma20 && ! ($hasBullishDivergence && $hasBullishReversal)) {
                $isBullish = false;
                $confidence = min($confidence, 65);
            }

            // 4. Intraday Breakdown / Top Loser Guard (dropping heavily today)
            // Saham yang turun tajam atau kena ARB tidak boleh direkomendasikan BUY
            if ($dayChangePct <= -3.5) {
                $isBullish = false;
                $confidence = min($confidence, 60);
            }
        }

        // Filter factors to match signal sentiment
        $bullishImpacts = ['BULLISH', 'STRONG_BULLISH'];
        $bearishImpacts = ['BEARISH', 'STRONG_BEARISH'];
        if ($isBullish) {
            $filteredFactors = array_values(array_filter($factors, fn ($f) => in_array($f['impact'], $bullishImpacts) || $f['impact'] === 'NEUTRAL'));
        } else {
            $filteredFactors = array_values(array_filter($factors, fn ($f) => in_array($f['impact'], $bearishImpacts) || $f['impact'] === 'NEUTRAL'));
        }
        if (empty($filteredFactors)) {
            $filteredFactors = $factors;
        }
        $factors = $filteredFactors;

        $indicators = [
            'rsi' => $currRsi,
            'ema20' => $currEma20,
            'ema50' => $currEma50,
            'ema200' => $currEma200,
            'macd_histogram' => $macd['current_histogram'],
            'stoch_k' => $stoch['current_k'],
            'stoch_d' => $stoch['current_d'],
            'atr' => $currAtr,
            'bollinger' => [
                'upper' => $bb['current_upper'],
                'middle' => $bb['current_middle'],
                'lower' => $bb['current_lower'],
                'is_squeeze' => $bb['is_squeeze'],
            ],
            'fibonacci' => $fibLevels,
            'pivots' => $pivotPoints,
            'relative_volume' => $relativeVol,
        ];

        return $this->generateFinalSignal($stock, $currentPrice, $currAtr, $isBullish, $confidence, $factors, $indicators, $barCount);
    }

    // -------------------------------------------------------------
    // BEI PRICE FRACTIONS & STEPPING HELPERS
    // -------------------------------------------------------------
    public static function beiFraction(float|int $price): int
    {
        if ($price < 200) {
            return 1;
        }
        if ($price < 500) {
            return 2;
        }
        if ($price < 2000) {
            return 5;
        }
        if ($price < 5000) {
            return 10;
        }

        return 25;
    }

    public static function roundToBei(float|int $price, string $mode = 'round'): int
    {
        $p = max(50, (int) round($price));
        $frac = self::beiFraction($p);
        if ($mode === 'down') {
            $rounded = (int) floor($p / $frac) * $frac;
        } elseif ($mode === 'up') {
            $rounded = (int) ceil($p / $frac) * $frac;
        } else {
            $rounded = (int) round($p / $frac) * $frac;
        }

        return max(50, $rounded);
    }

    public static function stepBeiFractions(int $price, int $steps): int
    {
        $p = max(50, $price);
        if ($steps > 0) {
            for ($i = 0; $i < $steps; $i++) {
                $p += self::beiFraction($p);
            }
        } elseif ($steps < 0) {
            for ($i = 0; $i < abs($steps); $i++) {
                $stepFrac = self::beiFraction($p - 1);
                $p = max(50, $p - $stepFrac);
            }
        }

        return $p;
    }

    // -------------------------------------------------------------
    // FINAL SIGNAL DETERMINATION & PRECISION CALCULATION
    // -------------------------------------------------------------
    protected function generateFinalSignal(Stock $stock, float $currentPrice, float $currAtr, bool $isBullish, int $confidence, array $factors, array $indicators, int $barCount = 0): array
    {
        $category = $stock->category ?? 'idx';
        $isLongOnly = config("trading.categories.{$category}", 'long_only') === 'long_only';

        if ($isLongOnly) {
            // SAHAM (IDX): Hanya STRONG BUY, BUY, NEUTRAL, AVOID
            if (! $isBullish) {
                // Cabang bearish menghasilkan AVOID tanpa rencana beli (hanya cut loss referensi)
                $signalType = 'AVOID';
                $entryPrice = null;
                $stopLoss = self::stepBeiFractions(self::roundToBei($currentPrice), -2);
                $takeProfit1 = null;
                $takeProfit2 = null;
                $takeProfit3 = null;
                $rrr = null;

                $notes = $this->buildAnalyticalRationale($stock, 'AVOID', $confidence, $indicators, $factors, (float) $currentPrice, (float) $stopLoss, null, null, null, null);
            } else {
                if ($confidence >= 82) {
                    $signalType = 'STRONG BUY';
                } elseif ($confidence >= 68) {
                    $signalType = 'BUY';
                } else {
                    $signalType = 'NEUTRAL';
                }

                if ($signalType === 'NEUTRAL') {
                    $entryPrice = null;
                    $stopLoss = null;
                    $takeProfit1 = null;
                    $takeProfit2 = null;
                    $takeProfit3 = null;
                    $rrr = null;
                    $notes = $this->buildAnalyticalRationale($stock, 'NEUTRAL', $confidence, $indicators, $factors, (float) $currentPrice, null, null, null, null, null);
                } else {
                    // Sinyal beli: area beli <= harga terakhir < TP1 < TP2 < TP3, dan cut_loss < area beli
                    $lastPrice = self::roundToBei($currentPrice);
                    $entryPrice = $lastPrice;

                    // Batas ARB -15%
                    $arbFloor = self::roundToBei($entryPrice * 0.85, 'up');

                    // Cut loss konservatif: 2.0% sampai 3.5%, minimal 2 fraksi di bawah entry
                    $maxCutLossAllowed = self::stepBeiFractions($entryPrice, -2);
                    $calcLoss = max($entryPrice * 0.02, min($entryPrice * 0.035, $currAtr * 1.0));
                    $rawStop = self::roundToBei($entryPrice - $calcLoss, 'down');

                    $stopLoss = min($rawStop, $maxCutLossAllowed);
                    $stopLoss = max($stopLoss, $arbFloor, 50);
                    if ($stopLoss >= $entryPrice) {
                        $stopLoss = self::stepBeiFractions($entryPrice, -2);
                    }

                    $risk = max(1, $entryPrice - $stopLoss);

                    // TP1 konservatif (+1.5% sampai +2.5%) agar mudah dicapai (HIT) mengamankan modal awal
                    $minTp1 = self::stepBeiFractions($lastPrice, 2);
                    $rawTp1 = self::roundToBei($entryPrice * 1.02, 'up');
                    $takeProfit1 = max($minTp1, $rawTp1);

                    // TP2 di atas TP1 (+3.5% sampai +5.0%)
                    $minTp2 = self::stepBeiFractions($takeProfit1, 2);
                    $rawTp2 = self::roundToBei($entryPrice * 1.045, 'up');
                    $takeProfit2 = max($minTp2, $rawTp2);

                    // TP3 di atas TP2 (+6.5% sampai +9.0%)
                    $minTp3 = self::stepBeiFractions($takeProfit2, 2);
                    $rawTp3 = self::roundToBei($entryPrice * 1.075, 'up');
                    $takeProfit3 = max($minTp3, $rawTp3);

                    $rrr = round(($takeProfit2 - $entryPrice) / max(1, $risk), 2);

                    $notes = $this->buildAnalyticalRationale($stock, $signalType, $confidence, $indicators, $factors, (float) $entryPrice, (float) $stopLoss, (float) $takeProfit1, (float) $takeProfit2, (float) $takeProfit3, (float) $rrr);
                }
            }
        } else {
            // INSTRUMEN LONG/SHORT (Forex & Komoditas): Mendukung BUY dan SELL
            if ($isBullish) {
                if ($confidence >= 82) {
                    $signalType = 'STRONG BUY';
                } elseif ($confidence >= 68) {
                    $signalType = 'BUY';
                } else {
                    $signalType = 'NEUTRAL';
                }

                $entryPrice = $currentPrice;
                $pip = (float) ($stock->pip_size ?: 0.0001);
                $stopLossDistance = max($currAtr * 1.5, $pip * 25);
                $stopLoss = round(max(0.0001, $entryPrice - $stopLossDistance), 5);
                $risk = max(0.0001, $entryPrice - $stopLoss);

                $takeProfit1 = round($entryPrice + ($risk * 1.5), 5);
                $takeProfit2 = round($entryPrice + ($risk * 2.5), 5);
                $takeProfit3 = round($entryPrice + ($risk * 4.0), 5);
                $rrr = round(($takeProfit2 - $entryPrice) / $risk, 2);

                $notes = "Struktur bullish forex/komoditas (Skor Konfluensi: {$confidence}/100). Setup BUY dengan R:R 1:{$rrr}. Bukan rekomendasi investasi.";
            } else {
                if ($confidence >= 82) {
                    $signalType = 'STRONG SELL';
                } elseif ($confidence >= 68) {
                    $signalType = 'SELL';
                } else {
                    $signalType = 'NEUTRAL';
                }

                $entryPrice = $currentPrice;
                $pip = (float) ($stock->pip_size ?: 0.0001);
                $stopLossDistance = max($currAtr * 1.5, $pip * 25);
                $stopLoss = round($entryPrice + $stopLossDistance, 5);
                $risk = max(0.0001, $stopLoss - $entryPrice);

                $takeProfit1 = round(max(0.0001, $entryPrice - ($risk * 1.5)), 5);
                $takeProfit2 = round(max(0.0001, $entryPrice - ($risk * 2.5)), 5);
                $takeProfit3 = round(max(0.0001, $entryPrice - ($risk * 4.0)), 5);
                $rrr = round(($entryPrice - $takeProfit2) / $risk, 2);

                $notes = "Struktur bearish forex/komoditas (Skor Konfluensi: {$confidence}/100). Setup SELL dengan R:R 1:{$rrr}. Bukan rekomendasi investasi.";
            }
        }

        return [
            'signal_type' => $signalType,
            'confidence_score' => $confidence,
            'entry_price' => $entryPrice,
            'stop_loss' => $stopLoss,
            'take_profit_1' => $takeProfit1,
            'take_profit_2' => $takeProfit2,
            'take_profit_3' => $takeProfit3,
            'risk_reward_ratio' => $rrr,
            'confluence_factors' => $factors,
            'notes' => $notes,
            'rationale' => $notes,
            'indicators' => $indicators,
            'bar_count' => $barCount,
            'bar_count_sufficient' => true,
            'insufficient_reason' => null,
        ];
    }

    protected function buildAnalyticalRationale(
        Stock $stock,
        string $signalType,
        int $confidence,
        array $indicators,
        array $factors,
        float $entryPrice,
        ?float $stopLoss,
        ?float $tp1,
        ?float $tp2,
        ?float $tp3,
        ?float $rrr
    ): string {
        $cleanSymbol = $stock->clean_symbol;
        $rsi = round((float) ($indicators['rsi'] ?? 50), 1);
        $relVol = (float) ($indicators['relative_volume'] ?? 1.0);

        if ($signalType === 'STRONG BUY' || $signalType === 'BUY') {
            $tp1Pct = $entryPrice > 0 && $tp1 ? round((($tp1 - $entryPrice) / $entryPrice) * 100, 2) : 0;
            $tp2Pct = $entryPrice > 0 && $tp2 ? round((($tp2 - $entryPrice) / $entryPrice) * 100, 2) : 0;
            $tp3Pct = $entryPrice > 0 && $tp3 ? round((($tp3 - $entryPrice) / $entryPrice) * 100, 2) : 0;
            $slPct = $entryPrice > 0 && $stopLoss ? round((($stopLoss - $entryPrice) / $entryPrice) * 100, 2) : 0;

            $strength = $signalType === 'STRONG BUY' ? 'sangat solid' : 'positif terkonfirmasi';
            $volDesc = $relVol >= 1.2 ? "didukung lonjakan volume {$relVol}x rata-rata (akumulasi institusional)" : 'didukung likuiditas pasar yang stabil';

            return "Alasan Analisis: {$cleanSymbol} menunjukkan struktur tren bullish yang {$strength} (Skor Konfluensi: {$confidence}/100). Harga bergerak di atas support dinamis EMA dengan momentum RSI ({$rsi}) di zona ekspansi sehat tanpa overbought. Volume {$volDesc}. Target profit disusun realistis dengan TP 1 di Rp ".number_format($tp1, 0, ',', '.')." (+{$tp1Pct}%) untuk peluang HIT tinggi, TP 2 di Rp ".number_format($tp2, 0, ',', '.')." (+{$tp2Pct}%), TP 3 di Rp ".number_format($tp3, 0, ',', '.')." (+{$tp3Pct}%), serta pembatasan risiko disiplin Cut Loss di Rp ".number_format($stopLoss, 0, ',', '.')." ({$slPct}%) dengan R:R 1:{$rrr}. Bukan rekomendasi investasi.";
        }

        if ($signalType === 'AVOID') {
            $slPrice = $stopLoss ? 'Rp '.number_format($stopLoss, 0, ',', '.') : 'area support terdekat';

            return "Alasan Analisis: HINDARI pembelian {$cleanSymbol} (Skor Konfluensi: {$confidence}/100). Struktur harga berada dalam fase distribusi / tekanan jual bearish di bawah rata-rata pergerakan EMA dan momentum RSI ({$rsi}) melemah. Tidak ada setup beli yang aman saat ini. Bagi pemegang saham, pasang proteksi risiko cut loss di {$slPrice} guna mengantisipasi pelemahan lebih dalam. Bukan rekomendasi investasi.";
        }

        return "Alasan Analisis: Pantau pergerakan {$cleanSymbol} (Skor Konfluensi: {$confidence}/100). Saham bergerak dalam rentang konsolidasi wait-and-see tanpa konfirmasi volume beli yang meyakinkan. Belum ada sinyal entri beli aman sampai terbentuk breakout resisten terkonfirmasi. Bukan rekomendasi investasi.";
    }

    public function analyzeStock(Stock $stock, array $candles = []): array
    {
        return $this->analyze($stock, $candles);
    }

    /**
     * Detect if an IDX stock is temporarily suspended by the exchange.
     * Indicators: Yahoo returns null volume for the latest trading day, or
     * the stock has had zero volume and zero price change for multiple days.
     */
    protected function isTemporarilySuspended(Stock $stock): bool
    {
        // Check via Yahoo Finance for null volume on last trading day
        $cacheKey = 'suspension_check_' . $stock->symbol;
        $cached = cache($cacheKey);
        if ($cached !== null) {
            return (bool) $cached;
        }

        try {
            $yahooService = app(YahooFinanceService::class);
            $rawData = $yahooService->getRawChartData($stock->symbol, '5d', '1d');

            if (! empty($rawData)) {
                $volumes = $rawData['indicators']['quote'][0]['volume'] ?? [];
                if (! empty($volumes)) {
                    $lastVol = end($volumes);
                    // null volume = suspended by exchange
                    if ($lastVol === null) {
                        cache([$cacheKey => true], now()->addMinutes(30));

                        return true;
                    }
                }
            }
        } catch (\Throwable $e) {
            // If Yahoo fails, fall back to DB check
        }

        // Fallback: check if stock has 0 volume and 0% change in DB
        if ((int) $stock->volume === 0 && abs((float) $stock->change_percent) < 0.01) {
            cache([$cacheKey => true], now()->addMinutes(30));

            return true;
        }

        cache([$cacheKey => false], now()->addMinutes(15));

        return false;
    }

    protected function temporarySuspendedSignal(Stock $stock): array
    {
        $price = (float) ($stock->current_price ?: 1000);
        $stop = self::stepBeiFractions(self::roundToBei($price), -4);

        return [
            'signal_type' => 'AVOID',
            'confidence_score' => 25,
            'entry_price' => null,
            'stop_loss' => $stop,
            'take_profit_1' => null,
            'take_profit_2' => null,
            'take_profit_3' => null,
            'risk_reward_ratio' => 0.0,
            'confluence_factors' => [
                [
                    'name' => 'Suspensi Perdagangan Sementara',
                    'category' => 'Regulatory',
                    'impact' => 'BEARISH',
                    'badge' => 'Suspend',
                    'detail' => 'Saham sedang disuspend sementara oleh bursa (tidak ada aktivitas perdagangan). Tidak boleh dibeli sampai suspensi dicabut.',
                ],
            ],
            'notes' => 'Saham sedang disuspend sementara oleh bursa. Tidak ada aktivitas perdagangan. Jangan membeli saham yang sedang disuspend. Bukan rekomendasi investasi.',
            'rationale' => 'Saham sedang disuspend sementara oleh bursa. Tidak ada aktivitas perdagangan. Jangan membeli saham yang sedang disuspend. Bukan rekomendasi investasi.',
            'indicators' => [],
            'bar_count' => 0,
            'bar_count_sufficient' => false,
            'insufficient_reason' => 'Saham sedang disuspend sementara oleh bursa.',
        ];
    }

    protected function suspendedSignal(Stock $stock): array
    {
        $price = (float) ($stock->current_price ?: 1000);
        $stop = self::stepBeiFractions(self::roundToBei($price), -4);

        return [
            'signal_type' => 'AVOID',
            'confidence_score' => 30,
            'entry_price' => null,
            'stop_loss' => $stop,
            'take_profit_1' => null,
            'take_profit_2' => null,
            'take_profit_3' => null,
            'risk_reward_ratio' => 0.0,
            'confluence_factors' => [
                [
                    'name' => 'Papan Pemantauan Khusus',
                    'category' => 'Regulatory',
                    'impact' => 'BEARISH',
                    'badge' => 'Suspend',
                    'detail' => 'Saham berada di papan Pemantauan Khusus BEI. Risiko delisting atau suspensi tinggi.',
                ],
            ],
            'notes' => 'Saham di papan Pemantauan Khusus (FCA/Suspend). Tidak layak investasi. Risiko delisting tinggi. Bukan rekomendasi investasi.',
            'rationale' => 'Saham di papan Pemantauan Khusus (FCA/Suspend). Tidak layak investasi. Risiko delisting tinggi. Bukan rekomendasi investasi.',
            'indicators' => [],
            'bar_count' => 0,
            'bar_count_sufficient' => false,
            'insufficient_reason' => 'Saham di papan Pemantauan Khusus tidak dianalisis untuk sinyal beli.',
        ];
    }

    protected function fallbackSignal(Stock $stock, int $barCount = 0): array
    {
        $price = (float) ($stock->current_price ?: 1000);
        $category = $stock->category ?? 'idx';
        $isLongOnly = config("trading.categories.{$category}", 'long_only') === 'long_only';

        if ($isLongOnly) {
            $lastPrice = self::roundToBei($price);
            $stop = self::stepBeiFractions($lastPrice, -4);

            return [
                'signal_type' => 'NEUTRAL',
                'confidence_score' => 45,
                'entry_price' => null,
                'stop_loss' => $stop,
                'take_profit_1' => null,
                'take_profit_2' => null,
                'take_profit_3' => null,
                'risk_reward_ratio' => 0.0,
                'confluence_factors' => [
                    [
                        'name' => 'Data Historis Terbatas',
                        'category' => 'Data Quality',
                        'impact' => 'NEUTRAL',
                        'badge' => '0 Pts',
                        'detail' => 'Jumlah bar data historis belum memenuhi syarat konfirmasi konfluensi (minimal 30 bar).',
                    ],
                ],
                'notes' => 'Data historis belum mencukupi untuk konfirmasi sinyal beli (Skor Konfluensi: 45/100). Status: PANTAU (Belum ada setup beli). Bukan rekomendasi investasi.',
                'indicators' => [],
                'bar_count' => $barCount,
                'bar_count_sufficient' => false,
                'insufficient_reason' => "Data historis tidak mencukupi ({$barCount} bar). Minimal 30 bar diperlukan untuk konfluensi penuh.",
            ];
        }

        return [
            'signal_type' => 'NEUTRAL',
            'confidence_score' => 45,
            'entry_price' => null,
            'stop_loss' => null,
            'take_profit_1' => null,
            'take_profit_2' => null,
            'take_profit_3' => null,
            'risk_reward_ratio' => 0.0,
            'confluence_factors' => [],
            'notes' => 'Data historis belum mencukupi untuk sinyal forex/komoditas (Skor Konfluensi: 45/100). Bukan rekomendasi investasi.',
            'indicators' => [],
            'bar_count' => $barCount,
            'bar_count_sufficient' => false,
            'insufficient_reason' => "Data historis tidak mencukupi ({$barCount} bar). Minimal 30 bar.",
        ];
    }
}
