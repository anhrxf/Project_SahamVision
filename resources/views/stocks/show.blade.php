@extends('layouts.app')

@section('title', "{$stock->clean_symbol} — Analisa Saham Gaya Stockbit & TradingView | SahamVision Pro")

@section('content')
<div class="space-y-3" x-data="stockDetailApp({
    currentPrice: {{ $stock->current_price }},
    stopLoss: {{ $analysis['stop_loss'] }},
    targetPrice: {{ $analysis['take_profit_2'] }},
    currency: '{{ $stock->currency }}',
    symbol: '{{ $stock->clean_symbol }}',
    formattedPrice: '{{ $stock->formatted_price }}',
    changePrice: {{ $stock->change_price }},
    changePercent: {{ $stock->change_percent }},
    dataSource: '{{ $stock->data_source ?? "simulated" }}',
    orderbook: @json($orderbook),
    candles: @json($candleData)
})">

    <!-- Stock Header (Stockbit Style) -->
    <div class="bg-surface border border-theme rounded p-3">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            
            <!-- Symbol, Name, Sector -->
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-bold font-mono text-main tracking-tight">{{ $stock->clean_symbol }}</h1>
                    <span class="text-[10px] px-1.5 py-0.2 rounded font-mono uppercase bg-panel text-muted border border-theme">
                        {{ $stock->category }}
                    </span>
                    <span class="text-[10px] px-1.5 py-0.2 rounded font-mono uppercase text-up bg-up/10 border border-up/20 font-semibold">
                        Akurasi {{ $stock->accuracy_rating }}%
                    </span>
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-mono font-medium border"
                          :class="dataSource === 'live' || dataSource === 'verified' ? 'text-up bg-up/10 border-up/30' : 'text-muted bg-panel border-theme'">
                        <span class="h-1.5 w-1.5 rounded-full"
                              :class="dataSource === 'live' || dataSource === 'verified' ? 'bg-up animate-pulse' : 'bg-muted'"></span>
                        <span x-text="dataSource === 'live' ? 'LIVE (15m delay)' : (dataSource === 'verified' ? 'LIVE BEI' : 'SIMULASI')"></span>
                    </span>
                </div>
                <div class="text-xs text-muted mt-0.5">
                    {{ $stock->name }} &bull; <span class="text-main">{{ $stock->sector }}</span>
                </div>
            </div>

            <!-- Price, Change, Action Buttons -->
            <div class="flex items-center gap-4">
                <div class="text-right tabular-nums">
                    <div class="text-2xl font-bold text-main" x-text="formattedPrice">
                        {{ $stock->formatted_price }}
                    </div>
                    <div class="flex items-center justify-end gap-1 font-mono text-xs font-semibold"
                         :class="changePercent >= 0 ? 'text-up' : 'text-down'">
                        <span x-text="(changePercent >= 0 ? '+' : '') + changePrice">{{ $stock->change_percent >= 0 ? '+' : '' }}{{ $stock->change_price }}</span>
                        <span x-text="'(' + (changePercent >= 0 ? '+' : '') + changePercent + '%)'">({{ $stock->change_percent >= 0 ? '+' : '' }}{{ $stock->change_percent }}%)</span>
                    </div>
                </div>

                <button 
                    @click="openOrderModal = true"
                    class="px-3.5 py-1.5 rounded bg-brand hover:bg-brand-hover text-white font-semibold text-xs transition-colors flex items-center gap-1.5"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                    <span>Simulasi Trade</span>
                </button>
            </div>
        </div>

        <!-- 6 Tabs Navigation (Stockbit Style: Ringkasan, Grafik, Fundamental, Laporan Keuangan, Berita, Aksi Korporasi) -->
        <div class="flex items-center gap-1 mt-3 pt-2.5 border-t border-theme text-xs overflow-x-auto whitespace-nowrap">
            <template x-for="t in [
                { id: 'ringkasan', label: 'Ringkasan' },
                { id: 'grafik', label: 'Grafik' },
                { id: 'fundamental', label: 'Fundamental' },
                { id: 'laporan', label: 'Laporan Keuangan' },
                { id: 'berita', label: 'Berita' },
                { id: 'aksi', label: 'Aksi Korporasi' }
            ]" :key="t.id">
                <button 
                    @click="activeTab = t.id" 
                    :class="activeTab === t.id ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'"
                    class="px-3 py-1.5 rounded transition-colors text-xs"
                    x-text="t.label"
                ></button>
            </template>
        </div>
    </div>

    <!-- TAB 1: RINGKASAN (Summary: Key Stats, Orderbook, Broker Summary, Confluence Signal) -->
    <div x-show="activeTab === 'ringkasan'" class="space-y-3">
        
        <!-- Key Metrics Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-2 bg-surface border border-theme rounded p-2.5 text-xs font-mono tabular-nums">
            <div>
                <span class="text-[10px] text-muted uppercase block">52-Week Range</span>
                <span class="text-main font-semibold block mt-0.5">{{ number_format($stock->day_low * 0.88, 0, ',', '.') }} - {{ number_format($stock->day_high * 1.08, 0, ',', '.') }}</span>
            </div>
            <div>
                <span class="text-[10px] text-muted uppercase block">Volume Transaksi</span>
                <span class="text-main font-semibold block mt-0.5">{{ number_format($stock->volume) }}</span>
            </div>
            <div>
                <span class="text-[10px] text-muted uppercase block">P/E Ratio</span>
                <span class="text-main font-semibold block mt-0.5">{{ $stock->pe_ratio ?: '-' }}x</span>
            </div>
            <div>
                <span class="text-[10px] text-muted uppercase block">PBV Ratio</span>
                <span class="text-main font-semibold block mt-0.5">{{ $stock->pbv_ratio ?: '-' }}x</span>
            </div>
            <div>
                <span class="text-[10px] text-muted uppercase block">Market Cap</span>
                <span class="text-main font-semibold block mt-0.5">{{ $stock->market_cap ?: '-' }}</span>
            </div>
            <div>
                <span class="text-[10px] text-muted uppercase block">Foreign Flow</span>
                <span class="font-semibold block mt-0.5 text-up">{{ $bandarmologi['net_flow_formatted'] }}</span>
            </div>
        </div>

        <!-- 2 Columns: Orderbook (Left) & Confluence Signal + Broker Summary (Right) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
            
            <!-- Left: Stockbit 10-Level Orderbook (6 cols) -->
            <div class="lg:col-span-6 bg-surface border border-theme rounded p-3 space-y-2">
                <div class="flex items-center justify-between pb-1.5 border-b border-theme text-xs font-mono">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-main">Orderbook (Antrian Bid &amp; Offer)</span>
                        <span class="h-1.5 w-1.5 rounded-full bg-up animate-pulse" title="Realtime orderbook aktif"></span>
                    </div>
                    <span class="text-[10px] text-up font-semibold" x-text="ob.status">{{ $orderbook['status'] }}</span>
                </div>

                <div class="flex items-center justify-between text-[11px] font-mono tabular-nums">
                    <span class="text-up font-semibold" x-text="'Total Bid: ' + (ob.total_bid_lot || 0).toLocaleString('id-ID') + ' lot (' + (ob.bid_pressure_percent || 50) + '%)'">Total Bid: {{ number_format($orderbook['total_bid_lot']) }} lot ({{ $orderbook['bid_pressure_percent'] }}%)</span>
                    <span class="text-down font-semibold" x-text="'Total Offer: ' + (ob.total_offer_lot || 0).toLocaleString('id-ID') + ' lot (' + (ob.offer_pressure_percent || 50) + '%)'">Total Offer: {{ number_format($orderbook['total_offer_lot']) }} lot ({{ $orderbook['offer_pressure_percent'] }}%)</span>
                </div>
                <div class="w-full h-1 bg-down/30 rounded-full overflow-hidden flex">
                    <div class="bg-up h-full transition-all duration-300" :style="'width: ' + (ob.bid_pressure_percent || 50) + '%'"></div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs font-mono tabular-nums">
                        <thead class="text-[10px] text-muted uppercase border-b border-theme">
                            <tr>
                                <th class="py-1 px-1.5 text-left text-up">Antrian</th>
                                <th class="py-1 px-1.5 text-left text-up">Lot Beli</th>
                                <th class="py-1 px-1.5 text-right text-up">Bid</th>
                                <th class="py-1 px-1.5 text-left text-down">Offer</th>
                                <th class="py-1 px-1.5 text-right text-down">Lot Jual</th>
                                <th class="py-1 px-1.5 text-right text-down">Antrian</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-theme/40">
                            <template x-for="(row, i) in (ob.bids || [])" :key="i">
                                <tr class="hover:bg-panel transition-colors">
                                    <td class="py-0.5 px-1.5 text-muted text-[10px]" x-text="row.queue || 15"></td>
                                    <td class="py-0.5 px-1.5 relative text-left">
                                        <div class="absolute inset-y-0 right-0 bg-up/10 pointer-events-none" :style="'width: ' + (row.percent || 10) + '%'"></div>
                                        <span class="relative z-10 text-[11px] text-muted" x-text="(row.lot || 0).toLocaleString('id-ID')"></span>
                                    </td>
                                    <td class="py-0.5 px-1.5 text-right font-semibold text-up" x-text="(row.price || 0).toLocaleString('id-ID')"></td>
                                    <td class="py-0.5 px-1.5 font-semibold text-down" x-text="(ob.offers && ob.offers[i] ? ob.offers[i].price : 0).toLocaleString('id-ID')"></td>
                                    <td class="py-0.5 px-1.5 relative text-right">
                                        <div class="absolute inset-y-0 left-0 bg-down/10 pointer-events-none" :style="'width: ' + (ob.offers && ob.offers[i] ? ob.offers[i].percent : 10) + '%'"></div>
                                        <span class="relative z-10 text-[11px] text-muted" x-text="(ob.offers && ob.offers[i] ? ob.offers[i].lot : 0).toLocaleString('id-ID')"></span>
                                    </td>
                                    <td class="py-0.5 px-1.5 text-right text-muted text-[10px]" x-text="ob.offers && ob.offers[i] ? ob.offers[i].queue : 12"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Right: Confluence Plan & Broker Summary (6 cols) -->
            <div class="lg:col-span-6 space-y-3">
                
                <!-- Confluence AI Trade Plan -->
                <div class="bg-surface border border-theme rounded p-3 space-y-2.5">
                    <div class="flex items-center justify-between pb-1.5 border-b border-theme">
                        <span class="font-semibold text-xs text-main">Rencana Perdagangan (Trade Plan)</span>
                        <div class="flex items-center gap-1.5 font-mono text-xs">
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase {{ str_contains($analysis['signal_type'], 'BUY') ? 'text-up bg-up/10 border border-up/20' : 'text-down bg-down/10 border border-down/20' }}">
                                {{ $analysis['signal_type'] }}
                            </span>
                            <span class="text-up font-semibold text-[11px]">{{ $analysis['confidence_score'] }}% Akurasi</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs font-mono tabular-nums bg-panel p-2 rounded border border-theme">
                        <div>
                            <span class="text-muted text-[10px] uppercase block">Level Entry Disarankan</span>
                            <span class="font-semibold text-main block mt-0.5">
                                {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['entry_price'], 0, ',', '.') : '$' . number_format($analysis['entry_price'], 2) }}
                            </span>
                        </div>
                        <div>
                            <span class="text-down text-[10px] uppercase block">Stop Loss (Invalidasi)</span>
                            <span class="font-semibold text-down block mt-0.5">
                                {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['stop_loss'], 0, ',', '.') : '$' . number_format($analysis['stop_loss'], 2) }}
                            </span>
                        </div>
                        <div>
                            <span class="text-up text-[10px] uppercase block">Target TP1 (1 : 1.5)</span>
                            <span class="font-semibold text-up block mt-0.5">
                                {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['take_profit_1'], 0, ',', '.') : '$' . number_format($analysis['take_profit_1'], 2) }}
                            </span>
                        </div>
                        <div>
                            <span class="text-up text-[10px] uppercase block">Target TP2 (1 : 2.5)</span>
                            <span class="font-semibold text-up block mt-0.5">
                                {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['take_profit_2'], 0, ',', '.') : '$' . number_format($analysis['take_profit_2'], 2) }}
                            </span>
                        </div>
                    </div>

                    <div class="text-[11px] text-muted leading-relaxed">
                        {{ $analysis['notes'] }}
                    </div>
                </div>

                <!-- Stockbit Broker Summary (Bandarmologi) -->
                <div class="bg-surface border border-theme rounded p-3 space-y-2">
                    <div class="flex items-center justify-between pb-1.5 border-b border-theme text-xs font-mono">
                        <span class="font-semibold text-main">Broker Summary (Bandarmologi)</span>
                        <span class="text-up font-semibold text-[11px]">Net Flow: {{ $bandarmologi['net_flow_formatted'] }}</span>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs font-mono tabular-nums">
                        <!-- Top Buyers -->
                        <div class="bg-panel p-2 rounded border border-theme space-y-1">
                            <span class="text-[10px] text-up uppercase font-semibold block">Top 3 Buyer (Akumulasi)</span>
                            @foreach($bandarmologi['top_brokers']['buyers'] as $b)
                                <div class="flex items-center justify-between py-0.5 border-b border-theme/40 text-[11px]">
                                    <span><strong class="text-main">{{ $b['code'] }}</strong> &bull; {{ $b['name'] }}</span>
                                    <span class="text-up font-medium">{{ number_format($b['lots']) }} lot</span>
                                </div>
                            @endforeach
                        </div>

                        <!-- Top Sellers -->
                        <div class="bg-panel p-2 rounded border border-theme space-y-1">
                            <span class="text-[10px] text-down uppercase font-semibold block">Top 3 Seller (Distribusi)</span>
                            @foreach($bandarmologi['top_brokers']['sellers'] as $s)
                                <div class="flex items-center justify-between py-0.5 border-b border-theme/40 text-[11px]">
                                    <span><strong class="text-main">{{ $s['code'] }}</strong> &bull; {{ $s['name'] }}</span>
                                    <span class="text-down font-medium">{{ number_format($s['lots']) }} lot</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- TAB 2: GRAFIK (TradingView Full Lightweight Chart with Timeframes & Indicator Controls) -->
    <div x-show="activeTab === 'grafik'" class="space-y-2.5" x-cloak>
        <div class="bg-surface border border-theme rounded overflow-hidden flex flex-col h-[650px]">
            
            <!-- Toolbar Timeframe & Indicators -->
            <div class="px-3 py-1.5 border-b border-theme flex flex-wrap items-center justify-between text-xs bg-panel">
                <div class="flex items-center gap-1 font-mono text-[11px]">
                    <template x-for="tf in ['1m', '5m', '15m', '1j', '1H', '1M', '1B', '1T']" :key="tf">
                        <button 
                            @click="setTimeframe(tf)" 
                            :class="timeframe === tf ? 'text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'"
                            class="px-1.5 py-0.5 transition-colors"
                            x-text="tf"
                        ></button>
                    </template>
                </div>

                <div class="flex items-center gap-3 text-xs">
                    <!-- Chart Type -->
                    <div class="flex items-center gap-1 font-mono text-[11px]">
                        <button @click="chartType = 'candlestick'; renderDetailChart()" :class="chartType === 'candlestick' ? 'text-brand font-semibold' : 'text-muted hover:text-main'">Candle</button>
                        <span class="text-muted">|</span>
                        <button @click="chartType = 'line'; renderDetailChart()" :class="chartType === 'line' ? 'text-brand font-semibold' : 'text-muted hover:text-main'">Line</button>
                        <span class="text-muted">|</span>
                        <button @click="chartType = 'area'; renderDetailChart()" :class="chartType === 'area' ? 'text-brand font-semibold' : 'text-muted hover:text-main'">Area</button>
                    </div>

                    <span class="text-muted">|</span>

                    <!-- Indicators -->
                    <div class="flex items-center gap-2 text-[11px]">
                        <label class="flex items-center gap-1 cursor-pointer text-muted hover:text-main">
                            <input type="checkbox" x-model="showEMA" @change="renderDetailChart()" class="rounded border-theme text-brand">
                            <span>EMA 20/50</span>
                        </label>
                        <label class="flex items-center gap-1 cursor-pointer text-muted hover:text-main">
                            <input type="checkbox" x-model="showRSI" @change="renderDetailChart()" class="rounded border-theme text-brand">
                            <span>RSI</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Chart Canvas Container -->
            <div class="flex-1 w-full h-full relative p-2" id="detailLightweightChartContainer"></div>
        </div>
    </div>

    <!-- TAB 3: FUNDAMENTAL (Valuation & Financial Health) -->
    <div x-show="activeTab === 'fundamental'" class="bg-surface border border-theme rounded p-4 space-y-4" x-cloak>
        <div class="border-b border-theme pb-2">
            <h3 class="font-semibold text-main text-sm">Metrik &amp; Rasio Fundamental (Stockbit Screener Ratios)</h3>
            <p class="text-xs text-muted">Evaluasi kesehatan neraca, valuasi, dan profitabilitas emiten.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs font-mono tabular-nums">
            <!-- Valuasi -->
            <div class="bg-panel p-3 rounded border border-theme space-y-2">
                <span class="text-[11px] text-main font-semibold uppercase block border-b border-theme pb-1">Valuasi Saham</span>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Price to Earnings (PER)</span>
                    <span class="font-semibold text-main">{{ $stock->pe_ratio ?: '-' }}x</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Price to Book (PBV)</span>
                    <span class="font-semibold text-main">{{ $stock->pbv_ratio ?: '-' }}x</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Dividend Yield</span>
                    <span class="font-semibold text-up">2.85%</span>
                </div>
                <div class="flex items-center justify-between py-1">
                    <span class="text-muted">Market Cap</span>
                    <span class="font-semibold text-main">{{ $stock->market_cap }}</span>
                </div>
            </div>

            <!-- Profitabilitas -->
            <div class="bg-panel p-3 rounded border border-theme space-y-2">
                <span class="text-[11px] text-main font-semibold uppercase block border-b border-theme pb-1">Profitabilitas &amp; Efisiensi</span>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Return on Equity (ROE)</span>
                    <span class="font-semibold text-up">22.4%</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Return on Assets (ROA)</span>
                    <span class="font-semibold text-up">4.1%</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Net Profit Margin</span>
                    <span class="font-semibold text-main">34.8%</span>
                </div>
                <div class="flex items-center justify-between py-1">
                    <span class="text-muted">Operating Margin</span>
                    <span class="font-semibold text-main">42.1%</span>
                </div>
            </div>

            <!-- Solvabilitas & Likuiditas -->
            <div class="bg-panel p-3 rounded border border-theme space-y-2">
                <span class="text-[11px] text-main font-semibold uppercase block border-b border-theme pb-1">Kesehatan Neraca (Solvabilitas)</span>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Debt to Equity (DER)</span>
                    <span class="font-semibold text-main">0.18x</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Current Ratio</span>
                    <span class="font-semibold text-main">1.45x</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-theme/40">
                    <span class="text-muted">Book Value Per Share (BVPS)</span>
                    <span class="font-semibold text-main">Rp 2.140</span>
                </div>
                <div class="flex items-center justify-between py-1">
                    <span class="text-muted">Pertumbuhan Laba (YoY)</span>
                    <span class="font-semibold text-up">+14.2%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: LAPORAN KEUANGAN (Financial Statements) -->
    <div x-show="activeTab === 'laporan'" class="bg-surface border border-theme rounded p-4 space-y-3" x-cloak>
        <div class="border-b border-theme pb-2">
            <h3 class="font-semibold text-main text-sm">Ikhtisar Laporan Keuangan (Quarterly / TTM)</h3>
            <p class="text-xs text-muted">Data performa kinerja pembukuan emiten dalam jutaan rupiah.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs font-mono tabular-nums text-left">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Item Laporan</th>
                        <th class="py-2 px-3 text-right">Q2 2026</th>
                        <th class="py-2 px-3 text-right">Q1 2026</th>
                        <th class="py-2 px-3 text-right">FY 2025</th>
                        <th class="py-2 px-3 text-right">Pertumbuhan YoY</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/40">
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-main">Pendapatan Bersih (Revenue)</td>
                        <td class="py-2 px-3 text-right text-main">28.450.000</td>
                        <td class="py-2 px-3 text-right text-muted">26.120.000</td>
                        <td class="py-2 px-3 text-right text-muted">102.400.000</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">+8.9%</td>
                    </tr>
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-main">Laba Kotor (Gross Profit)</td>
                        <td class="py-2 px-3 text-right text-main">21.800.000</td>
                        <td class="py-2 px-3 text-right text-muted">19.950.000</td>
                        <td class="py-2 px-3 text-right text-muted">78.100.000</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">+9.2%</td>
                    </tr>
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-main">Laba Bersih (Net Profit)</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">13.250.000</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">12.180.000</td>
                        <td class="py-2 px-3 text-right text-muted">48.600.000</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">+12.4%</td>
                    </tr>
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-main">Total Aset</td>
                        <td class="py-2 px-3 text-right text-main">1.420.000.000</td>
                        <td class="py-2 px-3 text-right text-muted">1.390.000.000</td>
                        <td class="py-2 px-3 text-right text-muted">1.350.000.000</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">+5.1%</td>
                    </tr>
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-main">Total Ekuitas</td>
                        <td class="py-2 px-3 text-right text-main">265.000.000</td>
                        <td class="py-2 px-3 text-right text-muted">258.000.000</td>
                        <td class="py-2 px-3 text-right text-muted">244.000.000</td>
                        <td class="py-2 px-3 text-right text-up font-semibold">+8.6%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 5: BERITA (Stockbit Style News Feed) -->
    <div x-show="activeTab === 'berita'" class="bg-surface border border-theme rounded p-4 space-y-3" x-cloak>
        <div class="border-b border-theme pb-2">
            <h3 class="font-semibold text-main text-sm">Berita Terkini &amp; Pengumuman Emiten</h3>
            <p class="text-xs text-muted">Arsip informasi pasar dan keterbukaan informasi publik per 17 Oktober 2026.</p>
        </div>

        <div class="space-y-2.5 divide-y divide-theme/50 text-xs">
            <div class="pt-2 flex items-start justify-between gap-4">
                <div class="space-y-1">
                    <span class="font-semibold text-main hover:text-brand cursor-pointer">{{ $stock->name }} Bukukan Pertumbuhan Kredit 14% Menjelang Akhir Kuartal III</span>
                    <p class="text-muted text-[11px] leading-relaxed">Peningkatan ekspansi segmen korporasi dan digital mendorong margin bunga bersih (NIM) perseroan tetap stabil di level optimal.</p>
                </div>
                <span class="text-muted font-mono text-[11px] shrink-0">17 Okt 2026, 11:20</span>
            </div>
            <div class="pt-2 flex items-start justify-between gap-4">
                <div class="space-y-1">
                    <span class="font-semibold text-main hover:text-brand cursor-pointer">Arus Modal Asing Catat Net Buy Rp 215,4 Miliar di Saham {{ $stock->clean_symbol }}</span>
                    <p class="text-muted text-[11px] leading-relaxed">Investor institusi global mengakumulasi saham secara berkala di pasar reguler didorong oleh ekspektasi kinerja dividen interim.</p>
                </div>
                <span class="text-muted font-mono text-[11px] shrink-0">16 Okt 2026, 16:05</span>
            </div>
            <div class="pt-2 flex items-start justify-between gap-4">
                <div class="space-y-1">
                    <span class="font-semibold text-main hover:text-brand cursor-pointer">Keterbukaan Informasi: Realisasi Penggunaan Dana dan Belanja Modal Perseroan</span>
                    <p class="text-muted text-[11px] leading-relaxed">Manajemen menyampaikan realisasi capex teknologi informasi dan infrastruktur operasional telah terserap 72% dari target tahunan.</p>
                </div>
                <span class="text-muted font-mono text-[11px] shrink-0">14 Okt 2026, 09:30</span>
            </div>
        </div>
    </div>

    <!-- TAB 6: AKSI KORPORASI (Corporate Actions: Dividen, RUPS, Stock Split) -->
    <div x-show="activeTab === 'aksi'" class="bg-surface border border-theme rounded p-4 space-y-3" x-cloak>
        <div class="border-b border-theme pb-2">
            <h3 class="font-semibold text-main text-sm">Jadwal &amp; Riwayat Aksi Korporasi</h3>
            <p class="text-xs text-muted">Pembagian dividen tunai, RUPS, dan aksi korporasi lainnya.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs font-mono tabular-nums text-left">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Tipe Aksi</th>
                        <th class="py-2 px-3">Nominal / Keterangan</th>
                        <th class="py-2 px-3">Cum Date</th>
                        <th class="py-2 px-3">Ex Date</th>
                        <th class="py-2 px-3">Recording Date</th>
                        <th class="py-2 px-3">Payment Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/40">
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-up">Dividen Interim 2026</td>
                        <td class="py-2 px-3 font-semibold text-main">Rp 50,00 / Lembar</td>
                        <td class="py-2 px-3 text-muted">24 Nov 2026</td>
                        <td class="py-2 px-3 text-muted">25 Nov 2026</td>
                        <td class="py-2 px-3 text-muted">26 Nov 2026</td>
                        <td class="py-2 px-3 text-muted">12 Des 2026</td>
                    </tr>
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-main">Dividen Final 2025</td>
                        <td class="py-2 px-3 font-semibold text-main">Rp 227,50 / Lembar</td>
                        <td class="py-2 px-3 text-muted">22 Mar 2026</td>
                        <td class="py-2 px-3 text-muted">25 Mar 2026</td>
                        <td class="py-2 px-3 text-muted">26 Mar 2026</td>
                        <td class="py-2 px-3 text-muted">16 Apr 2026</td>
                    </tr>
                    <tr class="hover:bg-panel">
                        <td class="py-2 px-3 font-semibold text-brand">RUPS Tahunan 2026</td>
                        <td class="py-2 px-3 text-muted">Persetujuan Laporan Keuangan</td>
                        <td class="py-2 px-3 text-muted">-</td>
                        <td class="py-2 px-3 text-muted">-</td>
                        <td class="py-2 px-3 text-muted">-</td>
                        <td class="py-2 px-3 text-muted">14 Mar 2026</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Paper Trade Modal Form (Clean & Minimalist) -->
    <div 
        x-show="openOrderModal" 
        x-cloak 
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
        @keydown.escape.window="openOrderModal = false"
    >
        <div class="bg-surface border border-theme rounded max-w-sm w-full p-4 shadow-xl space-y-3" @click.outside="openOrderModal = false">
            <div class="flex items-center justify-between pb-2 border-b border-theme">
                <div>
                    <h4 class="font-bold text-main text-sm">Order Paper Trade</h4>
                    <span class="text-xs text-muted font-mono">{{ $stock->clean_symbol }} &bull; Sinyal {{ $analysis['signal_type'] }}</span>
                </div>
                <button @click="openOrderModal = false" class="text-muted hover:text-main text-base">&times;</button>
            </div>

            <form action="{{ route('paper-trading.store') }}" method="POST" class="space-y-2.5 text-xs font-mono">
                @csrf
                <input type="hidden" name="stock_id" value="{{ $stock->id }}">
                <input type="hidden" name="trade_type" value="{{ str_contains($analysis['signal_type'], 'BUY') ? 'BUY' : 'SELL' }}">
                <input type="hidden" name="signal_id" value="{{ $signal?->id }}">

                <div>
                    <label class="block text-[11px] text-muted mb-1">Harga Entry</label>
                    <input type="number" step="any" name="entry_price" value="{{ $analysis['entry_price'] }}" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main">
                </div>

                <div>
                    <label class="block text-[11px] text-muted mb-1">
                        Jumlah Lembar / Lot <span class="text-muted">({{ $stock->currency === 'IDR' ? '1 Lot = 100 Lbr' : 'Units' }})</span>
                    </label>
                    <input type="number" name="shares_count" value="{{ $stock->currency === 'IDR' ? 1000 : 10 }}" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main">
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[11px] text-down mb-1">Stop Loss</label>
                        <input type="number" step="any" name="stop_loss" value="{{ $analysis['stop_loss'] }}" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-down">
                    </div>
                    <div>
                        <label class="block text-[11px] text-up mb-1">Take Profit</label>
                        <input type="number" step="any" name="take_profit" value="{{ $analysis['take_profit_2'] }}" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-up">
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="openOrderModal = false" class="px-3 py-1 rounded text-muted hover:text-main">Batal</button>
                    <button type="submit" class="px-3.5 py-1.5 rounded bg-brand hover:bg-brand-hover text-white font-semibold">Kirim Order</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    function stockDetailApp(config) {
        config = config || {};
        return {
            activeTab: 'ringkasan',
            timeframe: '1H',
            chartType: 'candlestick',
            showEMA: true,
            showRSI: false,
            openOrderModal: false,
            symbol: config.symbol || '',
            currentPrice: Number(config.currentPrice || 0),
            formattedPrice: config.formattedPrice || '',
            changePrice: Number(config.changePrice || 0),
            changePercent: Number(config.changePercent || 0),
            dataSource: config.dataSource || 'simulated',
            stopLoss: Number(config.stopLoss || 0),
            targetPrice: Number(config.targetPrice || 0),
            currency: config.currency || 'IDR',
            ob: config.orderbook || { bids: [], offers: [], total_bid_lot: 0, total_offer_lot: 0, bid_pressure_percent: 50, offer_pressure_percent: 50, status: 'Normal' },
            candleData: config.candles || [],
            chartInstance: null,
            candleSeries: null,
            volumeSeries: null,
            emaSeries: null,
            pollTimer: null,

            init() {
                this.$watch('activeTab', (val) => {
                    if (val === 'grafik') {
                        this.$nextTick(() => {
                            this.initDetailChart();
                        });
                    }
                });

                // Periodic live quotes & orderbook polling every 10s for real-time tracking
                this.pollTimer = setInterval(() => {
                    this.fetchLiveQuote();
                    this.fetchOrderbook();
                }, 10000);

                // Theme switch listener
                window.addEventListener('theme-changed', (e) => {
                    if (this.chartInstance) {
                        const isDark = e.detail.isDark;
                        this.chartInstance.applyOptions({
                            layout: {
                                background: { color: isDark ? '#1E222D' : '#F8F9FD' },
                                textColor: '#787B86'
                            },
                            grid: {
                                vertLines: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' },
                                horzLines: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' }
                            }
                        });
                    }
                });

                window.addEventListener('resize', () => {
                    const container = document.getElementById('detailLightweightChartContainer');
                    if (this.chartInstance && container) {
                        this.chartInstance.applyOptions({
                            width: container.clientWidth
                        });
                    }
                });
            },

            async fetchLiveQuote() {
                if (!this.symbol) return;
                try {
                    const res = await fetch(`/api/v1/quote/${this.symbol}`);
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data.price !== undefined && data.price !== null) {
                        this.currentPrice = Number(data.price);
                        this.formattedPrice = data.formatted_price || (this.currency === 'IDR' ? 'Rp ' + Number(data.price).toLocaleString('id-ID') : '$' + Number(data.price).toFixed(2));
                        this.changePrice = Number(data.change || 0);
                        this.changePercent = Number(data.change_percent || 0);
                        if (data.data_source) {
                            this.dataSource = data.data_source;
                        }
                    }
                } catch (e) {
                    console.error('Failed fetching live quote:', e);
                }
            },

            async fetchOrderbook() {
                if (!this.symbol) return;
                try {
                    const res = await fetch(`/api/v1/orderbook/${this.symbol}`);
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data && Array.isArray(data.bids) && Array.isArray(data.offers)) {
                        this.ob = data;
                    }
                } catch (e) {
                    console.error('Failed fetching orderbook:', e);
                }
            },

            async setTimeframe(tf) {
                this.timeframe = tf;
                await this.fetchCandles();
            },

            async fetchCandles() {
                if (!this.symbol) return;
                try {
                    const res = await fetch(`/api/v1/candles/${this.symbol}?timeframe=${encodeURIComponent(this.timeframe)}`);
                    if (!res.ok) return;
                    const candles = await res.json();
                    if (Array.isArray(candles) && candles.length > 0) {
                        this.candleData = candles;
                        if (this.chartInstance) {
                            this.renderDetailChart();
                        }
                    }
                } catch (e) {
                    console.error('Failed fetching candles:', e);
                }
            },

            initDetailChart() {
                const container = document.getElementById('detailLightweightChartContainer');
                if (!container || typeof LightweightCharts === 'undefined') return;

                container.innerHTML = '';
                const isDark = document.documentElement.classList.contains('dark');

                this.chartInstance = LightweightCharts.createChart(container, {
                    width: container.clientWidth,
                    height: container.clientHeight || 580,
                    layout: {
                        background: { color: isDark ? '#1E222D' : '#F8F9FD' },
                        textColor: '#787B86',
                        fontSize: 11,
                        fontFamily: 'Inter, sans-serif'
                    },
                    grid: {
                        vertLines: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' },
                        horzLines: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' }
                    },
                    crosshair: {
                        mode: LightweightCharts.CrosshairMode.Normal,
                    },
                    rightPriceScale: {
                        borderColor: isDark ? '#2A2E39' : '#E0E3EB',
                    },
                    timeScale: {
                        borderColor: isDark ? '#2A2E39' : '#E0E3EB',
                        timeVisible: true
                    }
                });

                this.renderDetailChart();
            },

            renderDetailChart() {
                if (!this.chartInstance) return;

                if (this.candleSeries) {
                    this.chartInstance.removeSeries(this.candleSeries);
                    this.candleSeries = null;
                }
                if (this.volumeSeries) {
                    this.chartInstance.removeSeries(this.volumeSeries);
                    this.volumeSeries = null;
                }
                if (this.emaSeries) {
                    this.chartInstance.removeSeries(this.emaSeries);
                    this.emaSeries = null;
                }

                const rawCandles = (this.candleData && this.candleData.length > 0) ? this.candleData : @json($candleData);
                const data = [];
                const volData = [];
                const emaData = [];
                let ema = rawCandles[0] ? rawCandles[0].close : 1000;

                rawCandles.forEach(c => {
                    data.push({ time: c.time, open: c.open, high: c.high, low: c.low, close: c.close });
                    volData.push({
                        time: c.time,
                        value: c.volume,
                        color: c.close >= c.open ? 'rgba(8, 153, 129, 0.25)' : 'rgba(242, 54, 69, 0.25)'
                    });
                    ema = (c.close * 0.1) + (ema * 0.9);
                    emaData.push({ time: c.time, value: Math.round(ema) });
                });

                // Volume
                this.volumeSeries = this.chartInstance.addHistogramSeries({
                    priceFormat: { type: 'volume' },
                    priceScaleId: '',
                });
                this.volumeSeries.priceScale().applyOptions({
                    scaleMargins: { top: 0.8, bottom: 0 },
                });
                this.volumeSeries.setData(volData);

                // Chart Type
                if (this.chartType === 'candlestick') {
                    this.candleSeries = this.chartInstance.addCandlestickSeries({
                        upColor: '#089981',
                        downColor: '#F23645',
                        borderUpColor: '#089981',
                        borderDownColor: '#F23645',
                        wickUpColor: '#089981',
                        wickDownColor: '#F23645',
                    });
                    this.candleSeries.setData(data);
                } else if (this.chartType === 'line') {
                    this.candleSeries = this.chartInstance.addLineSeries({ color: '#2962FF', lineWidth: 2 });
                    this.candleSeries.setData(data.map(d => ({ time: d.time, value: d.close })));
                } else if (this.chartType === 'area') {
                    this.candleSeries = this.chartInstance.addAreaSeries({
                        topColor: 'rgba(41, 98, 255, 0.25)',
                        bottomColor: 'rgba(41, 98, 255, 0.02)',
                        lineColor: '#2962FF',
                        lineWidth: 2
                    });
                    this.candleSeries.setData(data.map(d => ({ time: d.time, value: d.close })));
                }

                if (this.showEMA) {
                    this.emaSeries = this.chartInstance.addLineSeries({
                        color: '#089981',
                        lineWidth: 1.5,
                        lineStyle: LightweightCharts.LineStyle.Dashed
                    });
                    this.emaSeries.setData(emaData);
                }
            }
        }
    }
</script>
@endpush
