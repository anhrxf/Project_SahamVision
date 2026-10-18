@extends('layouts.app')

@section('title', ($stock->provider_symbol ?? $stock->symbol) . ' Analisa Forex | SahamVision Pro')

@section('content')
<div class="space-y-4" x-data="{
    lotSize: 1.00,
    pipSize: {{ $pipSize }},
    entryPrice: {{ $quote['price'] ?? $stock->current_price ?? 1.0 }},
    stopLoss: {{ $signal->stop_loss ?? ($quote['price'] * 0.99) }},
    takeProfit: {{ $signal->take_profit_1 ?? ($quote['price'] * 1.01) }},
    get stopLossPips() {
        if (!this.entryPrice || !this.stopLoss) return 0;
        return Math.abs(Math.round((this.entryPrice - this.stopLoss) / this.pipSize * 10) / 10);
    },
    get takeProfitPips() {
        if (!this.entryPrice || !this.takeProfit) return 0;
        return Math.abs(Math.round((this.takeProfit - this.entryPrice) / this.pipSize * 10) / 10);
    },
    get riskAmountUsd() {
        // Standard Lot: 100,000 unit
        return Math.round(this.lotSize * 100000 * this.pipSize * this.stopLossPips * 100) / 100;
    },
    get rewardAmountUsd() {
        return Math.round(this.lotSize * 100000 * this.pipSize * this.takeProfitPips * 100) / 100;
    }
}">

    <!-- Breadcrumb & Header Bar -->
    <div class="bg-surface border border-theme rounded-lg p-3 sm:p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ route('forex.index') }}" class="btn btn-ghost p-1.5 rounded" title="Kembali ke Daftar Forex">
                <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-bold text-main tracking-tight">
                        {{ $stock->provider_symbol ?? $stock->symbol }}
                    </h1>
                    <span class="pill text-xs {{ $stock->category === 'commodity' ? 'bg-amber-500/10 text-amber-500 border-amber-500/30' : 'bg-brand/10 text-brand border-brand/30' }}">
                        {{ $stock->category === 'commodity' ? 'Metals' : 'Forex' }}
                    </span>
                    <span class="pill text-xs bg-panel text-muted border-theme">
                        {{ $stock->currency_group ?? 'Major' }}
                    </span>
                    @if($stock->symbol === 'XAUUSD' || $stock->provider_symbol === 'GC=F')
                        <span class="pill text-xs bg-amber-500/10 text-amber-500 border-amber-500/30 font-medium">Gold Futures (GC=F), bukan spot</span>
                    @endif
                    @if(($quote['data_source'] ?? '') === 'verified')
                        <span class="pill text-xs bg-emerald-500/10 text-emerald-500 border-emerald-500/30">Terverifikasi</span>
                    @else
                        <span class="pill text-xs bg-sky-500/10 text-sky-500 border-sky-500/30">Tertunda ~15 mnt</span>
                    @endif
                </div>
                <div class="text-xs text-muted mt-0.5">
                    {{ $stock->name }} &bull; Diperbarui: {{ $quote['updated_at'] ?? now()->format('H:i:s') }}
                </div>
            </div>
        </div>

        <!-- Price Display -->
        <div class="flex items-center gap-4 border-t md:border-t-0 pt-2 md:pt-0 border-theme">
            <div class="text-right">
                <div class="text-2xl font-bold text-main tabular-nums tracking-tight">
                    {{ number_format($quote['price'], $decimals, '.', ',') }}
                </div>
                <div class="flex items-center justify-end gap-2 text-xs font-semibold tabular-nums {{ $quote['change'] >= 0 ? 'text-up' : 'text-down' }}">
                    <span>{{ ($quote['change'] >= 0 ? '+' : '') . number_format($quote['change'], $decimals, '.', ',') }}</span>
                    <span>({{ ($quote['pct'] >= 0 ? '+' : '') . number_format($quote['pct'], 2) }}%)</span>
                    <span class="pill text-[10px] {{ $quote['change'] >= 0 ? 'bg-up/10 text-up border-up/30' : 'bg-down/10 text-down border-down/30' }}">
                        {{ ($quote['change_pips'] >= 0 ? '+' : '') . $quote['change_pips'] }} Pips
                    </span>
                </div>
            </div>

            <div>
                <span class="pill text-xs {{ $isMarketOpen ? 'bg-up/10 text-up border-up/30' : 'bg-down/10 text-down border-down/30' }}">
                    {{ $isMarketOpen ? '● Pasar Buka' : '● Pasar Forex Tutup' }}
                </span>
            </div>
        </div>
    </div>

    @if(! $isMarketOpen)
        <div class="px-4 py-2.5 rounded-lg border border-amber-500/30 bg-amber-500/10 text-amber-500 text-xs flex items-center gap-2">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><strong>Pasar {{ $stock->category === 'commodity' ? 'komoditas' : 'forex' }} tutup</strong> pada akhir pekan (Sabtu-Minggu). Kuotasi dan spread di bawah mencerminkan harga penutupan sesi terakhir.</span>
        </div>
    @endif

    @if($stock->symbol === 'XAUUSD' || $stock->provider_symbol === 'GC=F')
        <div class="px-4 py-2.5 rounded-lg border border-amber-500/30 bg-amber-500/10 text-amber-400 text-xs flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 shrink-0 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span><strong>Instrumen Komoditas Emas:</strong> Data harga dan grafik bersumber dari <strong>Gold Futures (GC=F), bukan spot</strong>. Pergerakan 1 pip emas = $0.10 USD per troy ounce.</span>
            </div>
            <span class="pill text-[10px] bg-panel text-muted border-theme shrink-0">Comex Benchmark</span>
        </div>
    @endif

    <!-- Main Grid: Left Analysis & Chart, Right Forex Panels -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

        <!-- Left 2 Cols: Signal & Chart -->
        <div class="lg:col-span-2 space-y-4">

            <!-- Interactive Candlestick Chart -->
            <div class="bg-surface border border-theme rounded-lg p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-theme pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-main uppercase">Grafik Candlestick Harian (1D)</span>
                        @if($stock->symbol === 'XAUUSD' || $stock->provider_symbol === 'GC=F')
                            <span class="pill text-[10px] bg-amber-500/10 text-amber-500 border-amber-500/30 font-medium">Gold Futures (GC=F), bukan spot</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="text-[11px] text-muted">Sumber: <strong class="text-main">{{ ($candles['source'] ?? '') === 'db+yahoo' ? 'Dataset Historis + Yahoo' : 'Yahoo Finance' }}</strong></span>
                        <span class="pill text-[10px] bg-sky-500/10 text-sky-500 border-sky-500/30">Tertunda</span>
                    </div>
                </div>

                <!-- OHLC Legend -->
                <div class="flex flex-wrap items-center gap-3 text-xs font-mono tabular-nums text-muted bg-panel/50 px-2.5 py-1.5 rounded border border-theme">
                    <span>O: <strong class="text-main" id="forex-ohlc-open">-</strong></span>
                    <span>H: <strong class="text-up" id="forex-ohlc-high">-</strong></span>
                    <span>L: <strong class="text-down" id="forex-ohlc-low">-</strong></span>
                    <span>C: <strong class="text-main" id="forex-ohlc-close">-</strong></span>
                    <span>Vol: <strong class="text-main" id="forex-ohlc-vol">-</strong></span>
                </div>

                <!-- Chart Container -->
                <div class="w-full h-[380px] relative rounded overflow-hidden" id="forexCandlestickChart"></div>
            </div>

            <!-- Confluence Signal Card (Long/Short) -->
            <div class="bg-surface border border-theme rounded-lg p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-theme pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-muted uppercase">Sinyal Konfluensi Forex</span>
                        @php
                            $sigType = $signal->signal_type ?? 'NEUTRAL';
                            $sigBadge = match($sigType) {
                                'STRONG BUY'  => 'bg-up text-white',
                                'BUY'         => 'bg-up/15 text-up border border-up/30',
                                'STRONG SELL' => 'bg-down text-white',
                                'SELL'        => 'bg-down/15 text-down border border-down/30',
                                default       => 'bg-panel text-muted border border-theme',
                            };
                        @endphp
                        <span class="px-2.5 py-0.5 rounded text-xs font-bold tracking-wide {{ $sigBadge }}">
                            {{ $sigType }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="text-xs text-muted">Skor Konfluensi:</span>
                        <span class="font-bold text-main tabular-nums text-xs" title="Skor gabungan indikator, bukan probabilitas profit">
                            {{ $signal->confidence_score ?? 70 }}/100
                        </span>
                    </div>
                </div>

                <!-- Signal Levels Grid -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 text-xs">
                    <div class="bg-panel border border-theme rounded p-2.5">
                        <div class="text-[10px] text-muted uppercase font-semibold">Area Entry</div>
                        <div class="font-bold text-main tabular-nums text-sm mt-0.5">
                            {{ $signal->entry_price ? number_format($signal->entry_price, $decimals, '.', ',') : '-' }}
                        </div>
                    </div>

                    <div class="bg-panel border border-theme rounded p-2.5">
                        <div class="text-[10px] text-muted uppercase font-semibold text-down">Stop Loss</div>
                        <div class="font-bold text-down tabular-nums text-sm mt-0.5">
                            {{ $signal->stop_loss ? number_format($signal->stop_loss, $decimals, '.', ',') : '-' }}
                        </div>
                        @if($signal->entry_price && $signal->stop_loss)
                            @php
                                $slPips = round(abs($signal->entry_price - $signal->stop_loss) / $pipSize, 1);
                            @endphp
                            <div class="text-[10px] text-muted tabular-nums">{{ $slPips }} pips</div>
                        @endif
                    </div>

                    <div class="bg-panel border border-theme rounded p-2.5">
                        <div class="text-[10px] text-muted uppercase font-semibold text-up">Take Profit 1</div>
                        <div class="font-bold text-up tabular-nums text-sm mt-0.5">
                            {{ $signal->take_profit_1 ? number_format($signal->take_profit_1, $decimals, '.', ',') : '-' }}
                        </div>
                        @if($signal->entry_price && $signal->take_profit_1)
                            @php
                                $tp1Pips = round(abs($signal->take_profit_1 - $signal->entry_price) / $pipSize, 1);
                            @endphp
                            <div class="text-[10px] text-muted tabular-nums">{{ $tp1Pips }} pips</div>
                        @endif
                    </div>

                    <div class="bg-panel border border-theme rounded p-2.5">
                        <div class="text-[10px] text-muted uppercase font-semibold text-up">Risk / Reward</div>
                        <div class="font-bold text-main tabular-nums text-sm mt-0.5">
                            1:{{ $signal->risk_reward_ratio ?? '2.0' }}
                        </div>
                        @if($signal->take_profit_2)
                            <div class="text-[10px] text-muted tabular-nums">TP2: {{ number_format($signal->take_profit_2, $decimals, '.', ',') }}</div>
                        @endif
                    </div>
                </div>

                <div class="text-xs text-muted italic bg-panel/50 rounded p-2 border border-theme">
                    {{ $signal->notes ?? 'Setup trading forex multi-faktor. Bukan rekomendasi investasi.' }}
                </div>
            </div>

            <!-- Candlestick Overview Panel -->
            <div class="bg-surface border border-theme rounded-lg p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-theme pb-2">
                    <span class="text-xs font-semibold text-main uppercase">Kuotasi Sesi Harian</span>
                    <span class="text-[11px] text-muted tabular-nums">Pip Size: {{ $pipSize }}</span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                        <div class="text-muted text-[11px]">Open</div>
                        <div class="font-semibold text-main tabular-nums">{{ number_format($quote['open'] ?? $quote['price'], $decimals, '.', ',') }}</div>
                    </div>
                    <div>
                        <div class="text-muted text-[11px]">High</div>
                        <div class="font-semibold text-up tabular-nums">{{ number_format($quote['high'] ?? $quote['price'], $decimals, '.', ',') }}</div>
                    </div>
                    <div>
                        <div class="text-muted text-[11px]">Low</div>
                        <div class="font-semibold text-down tabular-nums">{{ number_format($quote['low'] ?? $quote['price'], $decimals, '.', ',') }}</div>
                    </div>
                    <div>
                        <div class="text-muted text-[11px]">Prev Close</div>
                        <div class="font-semibold text-main tabular-nums">{{ number_format($quote['prev_close'] ?? $quote['price'], $decimals, '.', ',') }}</div>
                    </div>
                </div>
            </div>

        </div>

        <!-- Right Col: Bid/Ask Panel & Paper Trading / Pip Calculator -->
        <div class="space-y-4">

            <!-- Bid / Ask / Spread Panel (Replacement for Order Book) -->
            <div class="bg-surface border border-theme rounded-lg p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-theme pb-2">
                    <span class="text-xs font-semibold text-main uppercase">Panel Bid / Ask / Spread</span>
                    <span class="pill text-[10px] {{ $isMarketOpen ? 'bg-up/10 text-up border-up/30' : 'bg-down/10 text-down border-down/30' }}">
                        {{ $isMarketOpen ? 'Live Spread' : 'Pasar Tutup' }}
                    </span>
                </div>

                @if($quote['bid'] !== null && $quote['ask'] !== null)
                    <div class="grid grid-cols-2 gap-2 text-center">
                        <div class="bg-panel border border-theme rounded p-2.5">
                            <div class="text-[10px] text-muted uppercase font-semibold">BID (Jual)</div>
                            <div class="text-lg font-bold text-down tabular-nums mt-0.5">
                                {{ number_format($quote['bid'], $decimals, '.', ',') }}
                            </div>
                        </div>
                        <div class="bg-panel border border-theme rounded p-2.5">
                            <div class="text-[10px] text-muted uppercase font-semibold">ASK (Beli)</div>
                            <div class="text-lg font-bold text-up tabular-nums mt-0.5">
                                {{ number_format($quote['ask'], $decimals, '.', ',') }}
                            </div>
                        </div>
                    </div>

                    <div class="bg-panel/75 border border-theme rounded p-2 text-center text-xs flex items-center justify-around">
                        <span class="text-muted">Spread Pasar:</span>
                        <span class="font-bold text-main tabular-nums">
                            {{ $quote['spread'] ?? round(($quote['ask'] - $quote['bid']) / $pipSize, 1) }} Pips
                        </span>
                    </div>
                @else
                    <div class="bg-panel border border-theme rounded p-4 text-center text-xs text-muted">
                        Bid/Ask tidak tersedia
                    </div>
                @endif
            </div>

            <!-- Pip Risk Calculator & Paper Trading Order -->
            <div class="bg-surface border border-theme rounded-lg p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-theme pb-2">
                    <span class="text-xs font-semibold text-main uppercase">Kalkulator Risiko Pips (100k Lot)</span>
                    <span class="pill text-[10px] bg-panel text-muted border-theme">1 Lot = 100.000 Unit</span>
                </div>

                <form method="POST" action="{{ route('paper-trading.store') }}" class="space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="stock_id" value="{{ $stock->id }}">
                    <input type="hidden" name="signal_id" value="{{ $signal->id ?? '' }}">

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="text-[11px] text-muted font-medium">Ukuran Lot</label>
                            <input 
                                type="number" 
                                step="0.01" 
                                min="0.01" 
                                max="100" 
                                name="lot_size" 
                                x-model.number="lotSize" 
                                class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-main tabular-nums focus:outline-none focus:border-brand mt-0.5"
                            >
                            <input type="hidden" name="shares_count" :value="Math.max(1, Math.round(lotSize * 100000))">
                        </div>

                        <div>
                            <label class="text-[11px] text-muted font-medium">Entry Price</label>
                            <input 
                                type="number" 
                                step="any" 
                                name="entry_price" 
                                x-model.number="entryPrice" 
                                class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-main tabular-nums focus:outline-none focus:border-brand mt-0.5"
                            >
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="text-[11px] text-muted font-medium">Stop Loss</label>
                            <input 
                                type="number" 
                                step="any" 
                                name="stop_loss" 
                                x-model.number="stopLoss" 
                                class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-down tabular-nums focus:outline-none focus:border-brand mt-0.5"
                            >
                            <div class="text-[10px] text-muted mt-0.5 tabular-nums">
                                <span x-text="stopLossPips"></span> Pips
                            </div>
                        </div>

                        <div>
                            <label class="text-[11px] text-muted font-medium">Take Profit</label>
                            <input 
                                type="number" 
                                step="any" 
                                name="take_profit" 
                                x-model.number="takeProfit" 
                                class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-up tabular-nums focus:outline-none focus:border-brand mt-0.5"
                            >
                            <div class="text-[10px] text-muted mt-0.5 tabular-nums">
                                <span x-text="takeProfitPips"></span> Pips
                            </div>
                        </div>
                    </div>

                    <!-- Risk/Reward Summary Box -->
                    <div class="bg-panel border border-theme rounded p-2.5 space-y-1 text-[11px]">
                        <div class="flex items-center justify-between">
                            <span class="text-muted">Estimasi Risiko ($):</span>
                            <span class="font-bold text-down tabular-nums">-$<span x-text="riskAmountUsd"></span></span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-muted">Estimasi Reward ($):</span>
                            <span class="font-bold text-up tabular-nums">+$<span x-text="rewardAmountUsd"></span></span>
                        </div>
                    </div>

                    <!-- Buy / Sell Action Buttons for Forex -->
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <button type="submit" name="trade_type" value="BUY" class="btn btn-primary py-2 font-bold flex items-center justify-center gap-1.5 bg-up hover:bg-up/90 text-white border-transparent">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                            </svg>
                            BUY (Long)
                        </button>
                        <button type="submit" name="trade_type" value="SELL" class="btn btn-danger py-2 font-bold flex items-center justify-center gap-1.5 bg-down hover:bg-down/90 text-white border-transparent">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 14l-7 7m0 0l-7-7m7 7V3" />
                            </svg>
                            SELL (Short)
                        </button>
                    </div>
                </form>
            </div>

        </div>

    </div>

</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('forexCandlestickChart');
    if (!container || typeof LightweightCharts === 'undefined') return;

    const rawData = @json($candles['data'] ?? []);
    if (!Array.isArray(rawData) || rawData.length === 0) {
        container.innerHTML = '<div class="flex items-center justify-center h-full text-muted text-xs">Data candlestick belum tersedia</div>';
        return;
    }

    const isDark = document.documentElement.classList.contains('dark') || 
                   window.matchMedia('(prefers-color-scheme: dark)').matches;

    const chart = LightweightCharts.createChart(container, {
        width: container.clientWidth || 600,
        height: 380,
        layout: {
            background: { color: 'transparent' },
            textColor: isDark ? '#94a3b8' : '#64748b',
            fontFamily: 'Inter, sans-serif',
            fontSize: 11,
        },
        grid: {
            vertLines: { color: isDark ? 'rgba(51, 65, 85, 0.25)' : 'rgba(226, 232, 240, 0.6)' },
            horzLines: { color: isDark ? 'rgba(51, 65, 85, 0.25)' : 'rgba(226, 232, 240, 0.6)' },
        },
        crosshair: {
            mode: LightweightCharts.CrosshairMode.Normal,
        },
        rightPriceScale: {
            borderColor: isDark ? '#334155' : '#cbd5e1',
            scaleMargins: {
                top: 0.1,
                bottom: 0.2,
            },
        },
        timeScale: {
            borderColor: isDark ? '#334155' : '#cbd5e1',
            timeVisible: true,
            secondsVisible: false,
        },
    });

    const candleSeries = chart.addCandlestickSeries({
        upColor: '#10b981',
        downColor: '#ef4444',
        borderUpColor: '#10b981',
        borderDownColor: '#ef4444',
        wickUpColor: '#10b981',
        wickDownColor: '#ef4444',
        priceFormat: {
            type: 'price',
            precision: {{ $decimals }},
            minMove: {{ $pipSize }},
        },
    });

    // Format and sort candle data
    const formattedData = rawData.map(c => ({
        time: c.time,
        open: Number(c.open),
        high: Number(c.high),
        low: Number(c.low),
        close: Number(c.close),
    })).sort((a, b) => (a.time > b.time ? 1 : -1));

    candleSeries.setData(formattedData);

    // Volume Series
    const volumeData = rawData.map(c => ({
        time: c.time,
        value: Number(c.volume || 0),
        color: Number(c.close) >= Number(c.open) ? 'rgba(16, 185, 129, 0.25)' : 'rgba(239, 68, 68, 0.25)',
    })).sort((a, b) => (a.time > b.time ? 1 : -1));

    const volumeSeries = chart.addHistogramSeries({
        priceFormat: { type: 'volume' },
        priceScaleId: '', // overlay
        scaleMargins: {
            top: 0.8,
            bottom: 0,
        },
    });
    volumeSeries.setData(volumeData);

    // Update OHLC Legend on hover
    const elO = document.getElementById('forex-ohlc-open');
    const elH = document.getElementById('forex-ohlc-high');
    const elL = document.getElementById('forex-ohlc-low');
    const elC = document.getElementById('forex-ohlc-close');
    const elV = document.getElementById('forex-ohlc-vol');

    const updateLegend = (bar, vol) => {
        if (!bar) return;
        if (elO) elO.textContent = Number(bar.open).toFixed({{ $decimals }});
        if (elH) elH.textContent = Number(bar.high).toFixed({{ $decimals }});
        if (elL) elL.textContent = Number(bar.low).toFixed({{ $decimals }});
        if (elC) elC.textContent = Number(bar.close).toFixed({{ $decimals }});
        if (elV) elV.textContent = vol !== undefined ? Number(vol).toLocaleString('id-ID') : '-';
    };

    if (formattedData.length > 0) {
        const lastBar = formattedData[formattedData.length - 1];
        const lastVol = volumeData[volumeData.length - 1]?.value;
        updateLegend(lastBar, lastVol);
    }

    chart.subscribeCrosshairMove(param => {
        if (!param || !param.time || !param.seriesData) {
            const lastBar = formattedData[formattedData.length - 1];
            const lastVol = volumeData[volumeData.length - 1]?.value;
            updateLegend(lastBar, lastVol);
            return;
        }
        const bar = param.seriesData.get(candleSeries);
        const vol = param.seriesData.get(volumeSeries)?.value;
        if (bar) updateLegend(bar, vol);
    });

    chart.timeScale().fitContent();

    // Responsive resize
    const resizeObserver = new ResizeObserver(entries => {
        if (entries[0] && entries[0].contentRect) {
            chart.applyOptions({
                width: entries[0].contentRect.width,
            });
        }
    });
    resizeObserver.observe(container);
});
</script>
@endpush
@endsection
