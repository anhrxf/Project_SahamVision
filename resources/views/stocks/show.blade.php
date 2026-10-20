@extends('layouts.app')

@section('title', "{$stock->clean_symbol} — Analisa Saham Gaya Stockbit & TradingView | SahamVision Pro")

@section('content')
<script>
    window.__STOCK_DETAIL_CONFIG__ = {
        currentPrice: {{ (float) ($stock->current_price ?? 0) }},
        dayHigh: {{ (float) ($stock->day_high ?? $stock->current_price ?? 0) }},
        dayLow: {{ (float) ($stock->day_low ?? $stock->current_price ?? 0) }},
        stopLoss: {{ (float) ($analysis['stop_loss'] ?? 0) }},
        targetPrice: {{ (float) ($analysis['take_profit_2'] ?? 0) }},
        currency: @json($stock->currency ?? 'IDR'),
        symbol: @json($stock->clean_symbol),
        fullSymbol: @json($stock->symbol),
        name: @json($stock->name),
        category: @json($stock->category ?? 'idx'),
        sector: @json($stock->sector ?? 'Umum'),
        accuracyRating: {{ (int) ($stock->accuracy_rating ?? 50) }},
        formattedPrice: @json($stock->formatted_price ?? ''),
        changePrice: {{ (float) ($stock->change_price ?? 0) }},
        changePercent: {{ (float) ($stock->change_percent ?? 0) }},
        dataSource: @json($stock->data_source ?? 'delayed'),
        isMarketOpen: @json((bool) config('market.market_open', false)),
        orderbook: @json($orderbook),
        candles: @json($candleData),
        analysis: @json($analysis),
        bandarmologi: @json($bandarmologi),
        tvSymbol: @json($tvSymbol ?? ('IDX:' . $stock->clean_symbol))
    };
</script>

<div class="space-y-3" x-data="stockDetailApp(window.__STOCK_DETAIL_CONFIG__)">

    <!-- Watchlist Fast-Switch Tab Strip (UI 6) -->
    <div class="bg-surface border border-theme rounded p-2 overflow-hidden shadow-xs" x-show="watchlistItems.length > 0" x-cloak>
        <div class="flex items-center justify-between text-xs mb-1.5 px-1 font-mono">
            <div class="flex items-center gap-1.5 text-muted">
                <svg class="w-3.5 h-3.5 text-amber-400 fill-amber-400" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                </svg>
                <span class="font-semibold text-main">Watchlist Aktif</span>
                <span class="text-[10px] text-muted hidden sm:inline">(Navigasi Asinkron Cepat Tanpa Reload)</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-[10px] text-muted font-mono" x-text="watchlistItems.length + ' Emiten'"></span>
                <div x-show="switchingStock" class="flex items-center gap-1 text-[10px] text-brand font-medium">
                    <svg class="animate-spin w-3 h-3" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <span>Memuat...</span>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 scrollbar-thin">
            <template x-for="item in watchlistItems" :key="item.symbol">
                <button type="button"
                        @click="switchStock(item.symbol)"
                        :class="item.symbol === symbol ? 'bg-brand/15 border-brand text-brand font-bold shadow-sm ring-1 ring-brand/30' : 'bg-panel border-theme text-muted hover:text-main hover:bg-surface'"
                        class="flex items-center gap-2 px-2.5 py-1 rounded border text-xs font-mono transition-all whitespace-nowrap shrink-0 group">
                    <span class="font-bold tracking-tight" x-text="item.symbol"></span>
                    <span class="text-[10px] font-semibold"
                          :class="item.change_percent >= 0 ? 'text-up' : 'text-down'"
                          x-text="(item.change_percent !== undefined ? (item.change_percent >= 0 ? '+' : '') + Number(item.change_percent).toFixed(1) + '%' : '')"></span>
                    <span x-show="item.symbol === symbol" class="w-1.5 h-1.5 rounded-full bg-brand"></span>
                </button>
            </template>
        </div>
    </div>

    <!-- Insufficient Bar-Count Warning Banner (UI 6) -->
    <div x-show="analysis && analysis.bar_count_sufficient === false"
         x-cloak
         class="bg-amber-500/10 border border-amber-500/30 rounded p-3 text-xs flex items-start gap-3 text-amber-200">
        <div class="p-1.5 rounded bg-amber-500/20 text-amber-400 shrink-0 mt-0.5">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
        </div>
        <div class="flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-bold text-amber-400 font-mono uppercase tracking-wide">Peringatan Kedalaman Data Historis</span>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-amber-500/20 text-amber-300 font-semibold border border-amber-500/30">
                    Kedalaman: <span x-text="analysis?.bar_count || 0"></span> / 30 Bar Min
                </span>
                <span class="text-[10px] text-muted font-mono">Status: Sinyal Preliminer</span>
            </div>
            <p class="text-secondary dark:text-dark-muted leading-relaxed" x-text="analysis?.insufficient_reason || 'Jumlah bar historis belum mencukupi untuk kalkulasi indikator jangka panjang seperti EMA-200, MACD, atau RSI-14. Sinyal konfluensi saat ini menggunakan perkiraan awal.'"></p>
            <div class="text-[11px] text-amber-400/90 pt-0.5 flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Indikator EMA-200, Bollinger Bands, dan MACD dinonaktifkan sementara hingga batas minimum 30 bar tercapai.</span>
            </div>
        </div>
    </div>

    <!-- Stock Header (Stockbit Style) -->
    <div class="bg-surface border border-theme rounded p-3">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            
            <!-- Symbol, Name, Sector -->
            <div>
                <div class="flex items-center gap-2">
                    <button 
                        type="button"
                        @click="$store.watchlist.toggle(symbol)"
                        :aria-label="$store.watchlist.has(symbol) ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                        :title="$store.watchlist.has(symbol) ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                        class="min-w-[32px] min-h-[32px] w-8 h-8 flex items-center justify-center p-1.5 rounded hover:bg-panel text-muted transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-brand"
                    >
                        <svg class="w-5 h-5 transition-colors"
                             :class="$store.watchlist.has(symbol) ? 'text-amber-400 fill-amber-400' : 'text-muted fill-none hover:text-main'"
                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" 
                                  d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                        </svg>
                    </button>
                    <h1 class="text-xl font-bold font-mono text-main tracking-tight" x-text="symbol">{{ $stock->clean_symbol }}</h1>
                    <span class="text-[10px] px-1.5 py-0.2 rounded font-mono uppercase bg-panel text-muted border border-theme" x-text="stockCategory">
                        {{ $stock->category }}
                    </span>
                    <span class="text-[10px] px-1.5 py-0.2 rounded font-mono uppercase text-up bg-up/10 border border-up/20 font-semibold" title="Skor gabungan indikator, bukan probabilitas profit">
                        Skor Konfluensi: <span x-text="accuracyRating">{{ $stock->accuracy_rating }}</span>/100
                    </span>
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-mono font-medium border"
                          :class="dataSource === 'verified' ? 'text-up bg-up/10 border-up/30' : (dataSource === 'delayed' ? 'text-yellow-400 bg-yellow-400/10 border-yellow-400/30' : 'text-muted bg-panel border-theme')">
                        <span class="h-1.5 w-1.5 rounded-full"
                              :class="dataSource === 'verified' ? 'bg-up' : (dataSource === 'delayed' ? 'bg-yellow-400' : 'bg-muted')"></span>
                        <span x-text="dataSource === 'verified' ? 'Terverifikasi' : (dataSource === 'delayed' ? 'Tertunda ~15 mnt' : (dataSource === 'estimate' ? 'Estimasi' : 'Database Pasar'))"></span>
                    </span>
                    @if($stock->last_price_sync_at)
                        <span class="text-[10px] text-muted font-mono">
                            {{ $stock->last_price_sync_at->format('H:i') }} WIB
                        </span>
                    @endif
                </div>
                <div class="text-xs text-muted mt-0.5">
                    <span x-text="stockName">{{ $stock->name }}</span> &bull; <span class="text-main" x-text="stockSector">{{ $stock->sector }}</span>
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
                    class="btn btn-primary text-xs"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                    <span>Simulasi Trade</span>
                </button>
            </div>
        </div>

        <!-- 7 Tabs Navigation (Stockbit Style: Ringkasan, Grafik, Analisa, Fundamental, Laporan Keuangan, Berita, Aksi Korporasi) -->
        <div class="flex items-center gap-1.5 mt-3 pt-2.5 border-t border-theme text-xs overflow-x-auto whitespace-nowrap">
            <template x-for="t in [
                { id: 'ringkasan', label: 'Ringkasan' },
                { id: 'grafik', label: 'Grafik Interaktif' },
                { id: 'analisa', label: 'Analisa Teknikal & AI' },
                { id: 'fundamental', label: 'Fundamental' },
                { id: 'laporan', label: 'Laporan Keuangan' },
                { id: 'berita', label: 'Berita' },
                { id: 'aksi', label: 'Aksi Korporasi' }
            ]" :key="t.id">
                <button 
                    @click="activeTab = t.id" 
                    :class="activeTab === t.id ? 'pill active' : 'pill'"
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
                        <span class="pill text-[10px]" :class="ob.is_market_open ? 'bg-up/10 text-up border-up/30' : 'bg-muted/10 text-muted border-theme'" x-text="ob.badge || '{{ $orderbook['badge'] ?? 'Tertunda' }}'"></span>
                        <span x-show="!ob.is_market_open" class="text-[10px] text-down font-medium">(Pasar tutup)</span>
                    </div>
                    <span class="text-[10px] text-muted tabular-nums" x-text="ob.updated_at ? 'Update ' + ob.updated_at : '{{ $orderbook['updated_at'] ?? '' }}'"></span>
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
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase"
                                  :class="analysis && analysis.signal_type && analysis.signal_type.includes('BUY') ? 'text-up bg-up/10 border border-up/20' : (analysis && analysis.signal_type === 'AVOID' ? 'text-down bg-down/10 border border-down/20' : 'text-muted bg-panel border-theme')"
                                  x-text="analysis?.signal_type || '{{ $analysis['signal_type'] }}'">
                                {{ $analysis['signal_type'] }}
                            </span>
                            <span class="text-up font-semibold text-[11px]" title="Skor gabungan indikator, bukan probabilitas profit">
                                Skor Konfluensi: <span x-text="analysis?.confidence_score ?? '{{ $analysis['confidence_score'] }}'">{{ $analysis['confidence_score'] }}</span>/100
                            </span>
                        </div>
                    </div>

                    <template x-if="!analysis || ['AVOID', 'NEUTRAL'].includes(analysis.signal_type) || !analysis.entry_price">
                        <div class="bg-panel p-3 rounded border border-theme text-xs space-y-1">
                            <div class="font-semibold text-muted uppercase tracking-wider text-[11px]">Belum ada setup beli</div>
                            <div x-show="analysis && analysis.stop_loss" class="text-[11px] text-down">
                                Referensi Cut Loss: <span x-text="formatCurrency(analysis?.stop_loss)"></span>
                            </div>
                            <p class="text-[11px] text-muted leading-relaxed" x-text="analysis?.notes || ''"></p>
                        </div>
                    </template>
                    <template x-if="analysis && !['AVOID', 'NEUTRAL'].includes(analysis.signal_type) && analysis.entry_price">
                        <div class="space-y-2">
                            <div class="grid grid-cols-2 gap-2 text-xs font-mono tabular-nums bg-panel p-2 rounded border border-theme">
                                <div>
                                    <span class="text-muted text-[10px] uppercase block">AREA BELI</span>
                                    <span class="font-semibold text-main block mt-0.5" x-text="formatCurrency(analysis.entry_price)">
                                        {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['entry_price'], 0, ',', '.') : '$' . number_format($analysis['entry_price'], 2) }}
                                    </span>
                                </div>
                                <div class="relative">
                                    <span class="text-down text-[10px] uppercase block" x-text="'CUT LOSS (' + calcPct(analysis.stop_loss, analysis.entry_price) + '%)'"></span>
                                    <span class="font-semibold text-down block mt-0.5" x-text="formatCurrency(analysis.stop_loss)">
                                        {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['stop_loss'], 0, ',', '.') : '$' . number_format($analysis['stop_loss'], 2) }}
                                    </span>
                                    <span x-show="isHit('sl')" class="inline-block mt-0.5 px-1 py-0.2 text-[9px] font-bold rounded bg-down text-white">TERKENA SL</span>
                                </div>
                                <div class="relative">
                                    <span class="text-up text-[10px] uppercase block" x-text="'TARGET TP 1 (+' + calcPct(analysis.take_profit_1, analysis.entry_price) + '%)'"></span>
                                    <span class="font-semibold text-up block mt-0.5" x-text="formatCurrency(analysis.take_profit_1)">
                                        {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['take_profit_1'], 0, ',', '.') : '$' . number_format($analysis['take_profit_1'], 2) }}
                                    </span>
                                    <span x-show="isHit('tp1')" class="inline-block mt-0.5 px-1 py-0.2 text-[9px] font-bold rounded bg-up text-white">HIT TP 1</span>
                                </div>
                                <div class="relative">
                                    <span class="text-up text-[10px] uppercase block" x-text="'TARGET TP 2 (+' + calcPct(analysis.take_profit_2, analysis.entry_price) + '%)'"></span>
                                    <span class="font-semibold text-up block mt-0.5" x-text="formatCurrency(analysis.take_profit_2)">
                                        {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['take_profit_2'], 0, ',', '.') : '$' . number_format($analysis['take_profit_2'], 2) }}
                                    </span>
                                    <span x-show="isHit('tp2')" class="inline-block mt-0.5 px-1 py-0.2 text-[9px] font-bold rounded bg-up text-white">HIT TP 2</span>
                                </div>
                                <div class="col-span-2 relative border-t border-theme/60 pt-1" x-show="analysis.take_profit_3">
                                    <span class="text-up text-[10px] uppercase block" x-text="'TARGET TP 3 (+' + calcPct(analysis.take_profit_3, analysis.entry_price) + '%)'"></span>
                                    <span class="font-semibold text-up block mt-0.5" x-text="formatCurrency(analysis.take_profit_3)">
                                        {{ $stock->currency === 'IDR' ? 'Rp ' . number_format($analysis['take_profit_3'] ?? 0, 0, ',', '.') : '$' . number_format($analysis['take_profit_3'] ?? 0, 2) }}
                                    </span>
                                    <span x-show="isHit('tp3')" class="inline-block mt-0.5 px-1 py-0.2 text-[9px] font-bold rounded bg-up text-white">HIT TP 3</span>
                                </div>
                            </div>

                            <div class="text-[11px] text-muted leading-relaxed bg-surface p-2 rounded border border-theme">
                                <span class="font-semibold text-main block text-[10px] uppercase mb-0.5">Analisa Rasional:</span>
                                <span x-text="analysis.notes">
                                    {{ $analysis['notes'] }}
                                </span>
                            </div>
                        </div>
                    </template>

                    <div class="text-[10px] text-muted italic">Bukan rekomendasi investasi.</div>

                    <div class="pt-1.5 border-t border-theme/60 flex items-center justify-between text-xs">
                        <span class="text-muted text-[11px]">Rincian <span x-text="analysis?.confluence_factors ? analysis.confluence_factors.length : {{ count($analysis['confluence_factors'] ?? []) }}"></span> faktor konfluensi terdeteksi</span>
                        <button @click="activeTab = 'analisa'" class="text-brand hover:underline font-semibold text-[11px] flex items-center gap-1">
                            <span>Buka Analisa Lengkap</span> &rarr;
                        </button>
                    </div>
                </div>

                <!-- Stockbit Broker Summary (Bandarmologi) -->
                <div class="bg-surface border border-theme rounded p-3 space-y-2">
                    <div class="flex items-center justify-between pb-1.5 border-b border-theme text-xs font-mono">
                        <span class="font-semibold text-main">Broker Summary (Bandarmologi)</span>
                        <span class="text-up font-semibold text-[11px]" x-text="'Net Flow: ' + (bandarmologi?.net_flow_formatted || '{{ $bandarmologi['net_flow_formatted'] }}')">
                            Net Flow: {{ $bandarmologi['net_flow_formatted'] }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs font-mono tabular-nums">
                        <!-- Top Buyers -->
                        <div class="bg-panel p-2 rounded border border-theme space-y-1">
                            <span class="text-[10px] text-up uppercase font-semibold block">Top 3 Buyer (Akumulasi)</span>
                            <template x-for="b in (bandarmologi?.top_brokers?.buyers || [])" :key="b.code">
                                <div class="flex items-center justify-between py-0.5 border-b border-theme/40 text-[11px]">
                                    <span><strong class="text-main" x-text="b.code"></strong> &bull; <span x-text="b.name"></span></span>
                                    <span class="text-up font-medium" x-text="Number(b.lots || 0).toLocaleString('id-ID') + ' lot'"></span>
                                </div>
                            </template>
                            @if(empty($bandarmologi['top_brokers']['buyers']))
                                <div class="text-[10px] text-muted py-1" x-show="!bandarmologi?.top_brokers?.buyers?.length">Tidak ada data akumulasi</div>
                            @endif
                        </div>

                        <!-- Top Sellers -->
                        <div class="bg-panel p-2 rounded border border-theme space-y-1">
                            <span class="text-[10px] text-down uppercase font-semibold block">Top 3 Seller (Distribusi)</span>
                            <template x-for="s in (bandarmologi?.top_brokers?.sellers || [])" :key="s.code">
                                <div class="flex items-center justify-between py-0.5 border-b border-theme/40 text-[11px]">
                                    <span><strong class="text-main" x-text="s.code"></strong> &bull; <span x-text="s.name"></span></span>
                                    <span class="text-down font-medium" x-text="Number(s.lots || 0).toLocaleString('id-ID') + ' lot'"></span>
                                </div>
                            </template>
                            @if(empty($bandarmologi['top_brokers']['sellers']))
                                <div class="text-[10px] text-muted py-1" x-show="!bandarmologi?.top_brokers?.sellers?.length">Tidak ada data distribusi</div>
                            @endif
                        </div>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- TAB 2: GRAFIK (TradingView Full Lightweight Chart with Timeframes & Indicator Controls & Multi-Grid 2x2) -->
    <div x-show="activeTab === 'grafik'" class="space-y-2.5" x-cloak>
        <div class="bg-surface border border-theme rounded overflow-hidden flex flex-col min-h-[660px]">
            
            <!-- Toolbar Timeframe & View Mode & Indicators -->
            <div class="px-3 py-1.5 border-b border-theme flex flex-wrap items-center justify-between text-xs bg-panel gap-2">
                
                <!-- Left: View Mode Toggle & Timeframe (Single Mode) -->
                <div class="flex items-center gap-2">
                    <!-- Single vs Multi-Grid 2x2 Toggle -->
                    <div class="flex items-center gap-1 bg-surface p-0.5 rounded border border-theme">
                        <button type="button" 
                                @click="setViewMode('single')" 
                                :class="viewMode === 'single' ? 'bg-panel text-main font-bold shadow-xs' : 'text-muted hover:text-main'" 
                                class="px-2 py-0.5 rounded text-[11px] transition-colors flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="3" y="3" width="18" height="18" rx="2" stroke-width="2"/></svg>
                            <span>Tunggal</span>
                        </button>
                        <button type="button" 
                                @click="setViewMode('grid')" 
                                :class="viewMode === 'grid' ? 'bg-panel text-main font-bold shadow-xs' : 'text-muted hover:text-main'" 
                                class="px-2 py-0.5 rounded text-[11px] transition-colors flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-width="2" d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg>
                            <span>Multi-Grid (2x2)</span>
                        </button>
                    </div>

                    <!-- Timeframe buttons (Only in Single Mode) -->
                    <div class="flex items-center gap-1 text-[11px]" x-show="viewMode === 'single'">
                        <template x-for="tf in timeframes" :key="tf.key">
                            <button 
                                @click="setTimeframe(tf.key)" 
                                :class="timeframe === tf.key ? 'pill active' : 'pill'"
                                x-text="tf.label"
                            ></button>
                        </template>
                    </div>

                    <!-- Multi-Grid Label (Only in Grid Mode) -->
                    <div x-show="viewMode === 'grid'" class="text-[11px] text-muted font-mono hidden sm:flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-brand animate-pulse"></span>
                        <span>4-Pane Sinkron: 1D (Daily) &bull; 15m (Intraday) &bull; IHSG Benchmark &bull; 1H (Jam)</span>
                    </div>
                </div>

                <!-- Right: Chart Type & Indicators (Single Mode) -->
                <div class="flex items-center gap-3 text-xs" x-show="viewMode === 'single'">
                    <!-- Chart Type -->
                    <div class="flex items-center gap-1 text-[11px]">
                        <button @click="chartType = 'candlestick'; renderDetailChart()" :class="chartType === 'candlestick' ? 'pill active' : 'pill'">Candle</button>
                        <button @click="chartType = 'line'; renderDetailChart()" :class="chartType === 'line' ? 'pill active' : 'pill'">Line</button>
                        <button @click="chartType = 'area'; renderDetailChart()" :class="chartType === 'area' ? 'pill active' : 'pill'">Area</button>
                    </div>

                    <span class="text-muted">|</span>

                    <!-- Indicators -->
                    <div class="flex items-center gap-2 text-[11px]">
                        <label class="flex items-center gap-1 cursor-pointer text-muted hover:text-main">
                            <input type="checkbox" x-model="showEMA" @change="renderDetailChart()" class="rounded border-theme text-brand">
                            <span>EMA 20</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Single Chart View -->
            <div x-show="viewMode === 'single'" class="flex flex-col flex-1 h-[600px]">
                <!-- Crosshair OHLC Legend Strip -->
                <div class="px-3 py-1 bg-surface border-b border-theme text-[11px] font-mono flex items-center gap-4 text-muted tabular-nums">
                    <span>O: <strong class="text-main" x-text="ohlc.open"></strong></span>
                    <span>H: <strong class="text-main" x-text="ohlc.high"></strong></span>
                    <span>L: <strong class="text-main" x-text="ohlc.low"></strong></span>
                    <span>C: <strong class="text-main" x-text="ohlc.close"></strong></span>
                    <span>Vol: <strong class="text-main" x-text="ohlc.volume"></strong></span>
                </div>

                <!-- Chart Canvas Container -->
                <div class="flex-1 w-full h-full relative p-2" id="detailLightweightChartContainer"></div>
            </div>

            <!-- Multi-Chart Grid (2x2) View -->
            <div x-show="viewMode === 'grid'" class="flex-1 p-2 bg-panel grid grid-cols-1 md:grid-cols-2 gap-2 min-h-[640px]">
                
                <!-- Pane 1: Stock 1D (Daily) -->
                <div class="bg-surface border border-theme rounded p-2 flex flex-col h-[320px]">
                    <div class="flex items-center justify-between pb-1 mb-1 border-b border-theme text-xs font-mono">
                        <div class="flex items-center gap-1.5 font-semibold text-main">
                            <span class="w-1.5 h-1.5 rounded-full bg-brand"></span>
                            <span x-text="symbol + ' - Daily (1D)'"></span>
                        </div>
                        <span class="text-[10px] text-muted">Jangka Menengah</span>
                    </div>
                    <div class="flex-1 w-full h-full relative" id="gridChart_stock_1d"></div>
                </div>

                <!-- Pane 2: Stock 15m (Intraday) -->
                <div class="bg-surface border border-theme rounded p-2 flex flex-col h-[320px]">
                    <div class="flex items-center justify-between pb-1 mb-1 border-b border-theme text-xs font-mono">
                        <div class="flex items-center gap-1.5 font-semibold text-main">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            <span x-text="symbol + ' - 15 Menit (Intraday)'"></span>
                        </div>
                        <span class="text-[10px] text-muted">Aksi Harga Pendek</span>
                    </div>
                    <div class="flex-1 w-full h-full relative" id="gridChart_stock_15m"></div>
                </div>

                <!-- Pane 3: IHSG Benchmark (^JKSE 1D) -->
                <div class="bg-surface border border-theme rounded p-2 flex flex-col h-[320px]">
                    <div class="flex items-center justify-between pb-1 mb-1 border-b border-theme text-xs font-mono">
                        <div class="flex items-center gap-1.5 font-semibold text-main">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            <span>IHSG Komposit (^JKSE) - 1D</span>
                        </div>
                        <span class="text-[10px] text-muted">Tolok Ukur Pasar</span>
                    </div>
                    <div class="flex-1 w-full h-full relative" id="gridChart_ihsg"></div>
                </div>

                <!-- Pane 4: Stock 1H (Hourly) -->
                <div class="bg-surface border border-theme rounded p-2 flex flex-col h-[320px]">
                    <div class="flex items-center justify-between pb-1 mb-1 border-b border-theme text-xs font-mono">
                        <div class="flex items-center gap-1.5 font-semibold text-main">
                            <span class="w-1.5 h-1.5 rounded-full bg-cyan-500"></span>
                            <span x-text="symbol + ' - 1 Jam (1H)'"></span>
                        </div>
                        <span class="text-[10px] text-muted">Multi-Timeframe Trend</span>
                    </div>
                    <div class="flex-1 w-full h-full relative" id="gridChart_stock_1h"></div>
                </div>

            </div>

        </div>
    </div>

    <!-- TAB 3: ANALISA TEKNIKAL & AI (Multi-Factor Confluence & Technical Matrix) -->
    <div x-show="activeTab === 'analisa'" class="space-y-3" x-cloak>
        <!-- Signal Summary Card -->
        <div class="bg-surface border border-theme rounded p-4 space-y-3">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-3 border-b border-theme">
                <div class="flex items-center gap-3">
                    <span class="px-3 py-1 rounded text-xs font-bold font-mono uppercase"
                          :class="analysis && analysis.signal_type && analysis.signal_type.includes('BUY') ? 'text-up bg-up/10 border border-up/30' : (analysis && (analysis.signal_type === 'SELL' || analysis.signal_type === 'STRONG SELL') ? 'text-down bg-down/10 border border-down/30' : 'text-muted bg-panel border-theme')"
                          x-text="analysis?.signal_type || '-'"></span>
                    <div>
                        <div class="font-semibold text-sm text-main">Sinyal Konfluensi Multi-Faktor SahamVision AI</div>
                        <div class="text-xs text-muted">Kombinasi analisis indikator teknikal institusional, volume price action, dan aliran dana bandarmologi.</div>
                    </div>
                </div>
                <div class="flex items-center gap-2 font-mono text-xs">
                    <span class="text-muted" title="Skor gabungan indikator, bukan probabilitas profit">Skor Konfluensi:</span>
                    <span class="text-base font-bold"
                          :class="(analysis?.confidence_score || 0) >= 75 ? 'text-up' : 'text-main'"
                          x-text="(analysis?.confidence_score || 0) + '/100'"></span>
                </div>
            </div>

            <!-- Trade Plan Targets (reactive) -->
            <template x-if="!analysis || ['AVOID', 'NEUTRAL'].includes(analysis.signal_type) || !analysis.entry_price">
                <div class="bg-panel p-3 rounded border border-theme text-xs space-y-1 font-mono">
                    <div class="font-semibold text-muted uppercase tracking-wider text-[11px]">Belum ada setup beli</div>
                    <div x-show="analysis && analysis.stop_loss" class="text-[11px] text-down">
                        Referensi Cut Loss: <span x-text="formatCurrency(analysis?.stop_loss)"></span>
                    </div>
                </div>
            </template>
            <template x-if="analysis && !['AVOID', 'NEUTRAL'].includes(analysis.signal_type) && analysis.entry_price">
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 font-mono tabular-nums text-xs">
                    <div class="bg-panel p-2.5 rounded border border-theme">
                        <span class="text-[10px] text-muted uppercase block">AREA BELI</span>
                        <span class="font-bold text-main block mt-1" x-text="formatCurrency(analysis.entry_price)"></span>
                    </div>
                    <div class="bg-panel p-2.5 rounded border border-theme">
                        <span class="text-[10px] text-down uppercase block" x-text="'CUT LOSS (' + calcPct(analysis.stop_loss, analysis.entry_price) + '%)'"></span>
                        <span class="font-bold text-down block mt-1" x-text="formatCurrency(analysis.stop_loss)"></span>
                        <span x-show="isHit('sl')" class="inline-block mt-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-down text-white">TERKENA SL</span>
                    </div>
                    <div class="bg-panel p-2.5 rounded border border-theme">
                        <span class="text-[10px] text-up uppercase block" x-text="'TARGET TP 1 (+' + calcPct(analysis.take_profit_1, analysis.entry_price) + '%)'"></span>
                        <span class="font-bold text-up block mt-1" x-text="formatCurrency(analysis.take_profit_1)"></span>
                        <span x-show="isHit('tp1')" class="inline-block mt-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-up text-white">HIT TP 1</span>
                    </div>
                    <div class="bg-panel p-2.5 rounded border border-theme">
                        <span class="text-[10px] text-up uppercase block" x-text="'TARGET TP 2 (+' + calcPct(analysis.take_profit_2, analysis.entry_price) + '%)'"></span>
                        <span class="font-bold text-up block mt-1" x-text="formatCurrency(analysis.take_profit_2)"></span>
                        <span x-show="isHit('tp2')" class="inline-block mt-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-up text-white">HIT TP 2</span>
                    </div>
                    <div class="bg-panel p-2.5 rounded border border-theme">
                        <span class="text-[10px] text-up uppercase block" x-text="'TARGET TP 3 (+' + calcPct(analysis.take_profit_3, analysis.entry_price) + '%)'"></span>
                        <span class="font-bold text-up block mt-1" x-text="formatCurrency(analysis.take_profit_3)"></span>
                        <span x-show="isHit('tp3')" class="inline-block mt-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-up text-white">HIT TP 3</span>
                    </div>
                    <div class="bg-panel p-2.5 rounded border border-theme">
                        <span class="text-[10px] text-muted uppercase block">Risk:Reward Ratio</span>
                        <span class="font-bold text-main block mt-1" x-text="'1 : ' + (analysis.risk_reward_ratio || '-')"></span>
                    </div>
                </div>
            </template>

            <!-- Notes summary (reactive) -->
            <div class="bg-panel/50 border border-theme/60 rounded p-3 text-xs text-muted leading-relaxed flex items-start justify-between gap-2">
                <div class="flex items-start gap-2">
                    <svg class="w-4 h-4 text-brand shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div>
                        <span class="font-semibold text-main block text-[10px] uppercase mb-0.5">Analisa Rasional:</span>
                        <span x-text="analysis?.notes || ''"></span>
                    </div>
                </div>
                <span class="text-[10px] text-muted italic whitespace-nowrap">Bukan rekomendasi investasi.</span>
            </div>
        </div>

        <!-- 2 Columns: Confluence Factors Breakdown (Left) & Technical Indicators Matrix (Right) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
            
            <!-- Confluence Factors List (7 cols) - reactive -->
            <div class="lg:col-span-7 bg-surface border border-theme rounded p-3 space-y-2.5">
                <div class="flex items-center justify-between border-b border-theme pb-2">
                    <span class="font-semibold text-xs text-main">Rincian Faktor Konfluensi Terdeteksi</span>
                    <span class="text-[10px] text-muted font-mono" x-text="(analysis?.confluence_factors?.length || 0) + ' Faktor Aktif'"></span>
                </div>

                <div class="space-y-2">
                    <template x-if="analysis && analysis.confluence_factors && analysis.confluence_factors.length > 0">
                        <div class="space-y-2">
                            <template x-for="(factor, fi) in analysis.confluence_factors" :key="fi">
                                <div class="bg-panel p-2.5 rounded border border-theme flex items-start justify-between gap-3 text-xs">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <span class="text-[10px] px-1.5 py-0.2 rounded font-mono uppercase bg-main text-muted border border-theme" x-text="factor.category || 'Analisa'"></span>
                                            <span class="font-semibold text-main" x-text="factor.name"></span>
                                        </div>
                                        <div class="text-[11px] text-muted leading-relaxed" x-text="factor.detail"></div>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase"
                                              :class="(factor.impact === 'BULLISH' || factor.impact === 'STRONG_BULLISH') ? 'text-up bg-up/10 border border-up/20' : ((factor.impact === 'BEARISH' || factor.impact === 'STRONG_BEARISH') ? 'text-down bg-down/10 border border-down/20' : 'text-muted bg-panel border border-theme')"
                                              x-text="factor.badge || factor.impact"></span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="!analysis || !analysis.confluence_factors || analysis.confluence_factors.length === 0">
                        <div class="p-4 text-center text-muted text-xs">
                            Belum ada faktor konfluensi dominan terdeteksi pada rentang harga saat ini.
                        </div>
                    </template>
                </div>
            </div>

            <!-- Technical Indicators Matrix (5 cols) - reactive -->
            <div class="lg:col-span-5 space-y-3">
                <!-- Indikator Kunci -->
                <div class="bg-surface border border-theme rounded p-3 space-y-2">
                    <div class="border-b border-theme pb-1.5 font-semibold text-xs text-main">
                        Matriks Indikator Teknikal (1D)
                    </div>

                    <div class="space-y-1.5 text-xs font-mono tabular-nums">
                        <div class="flex items-center justify-between p-2 rounded bg-panel border border-theme">
                            <span class="text-muted">RSI (14 Periode)</span>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-main" x-text="Math.round((analysis?.indicators?.rsi || 50) * 10) / 10"></span>
                                <span class="text-[10px] px-1.5 py-0.2 rounded font-semibold"
                                      :class="(analysis?.indicators?.rsi || 50) >= 70 ? 'text-down bg-down/10' : ((analysis?.indicators?.rsi || 50) <= 30 ? 'text-up bg-up/10' : 'text-muted bg-main')"
                                      x-text="(analysis?.indicators?.rsi || 50) >= 70 ? 'Overbought' : ((analysis?.indicators?.rsi || 50) <= 30 ? 'Oversold' : 'Netral')"></span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between p-2 rounded bg-panel border border-theme">
                            <span class="text-muted">Stochastic (14, 3)</span>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-main" x-text="'%K ' + (Math.round((analysis?.indicators?.stoch_k || 50) * 10) / 10) + ' / %D ' + (Math.round((analysis?.indicators?.stoch_d || 50) * 10) / 10)"></span>
                                <span class="text-[10px] px-1.5 py-0.2 rounded font-semibold"
                                      :class="(analysis?.indicators?.stoch_k || 50) > (analysis?.indicators?.stoch_d || 50) ? 'text-up bg-up/10' : 'text-down bg-down/10'"
                                      x-text="(analysis?.indicators?.stoch_k || 50) > (analysis?.indicators?.stoch_d || 50) ? 'Bullish Cross' : 'Bearish Cross'"></span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between p-2 rounded bg-panel border border-theme">
                            <span class="text-muted">EMA Ribbon (20 / 50 / 200)</span>
                            <div class="text-right">
                                <div class="font-bold text-main text-[11px]" x-text="Number(analysis?.indicators?.ema20 || 0).toLocaleString('id-ID') + ' / ' + Number(analysis?.indicators?.ema50 || 0).toLocaleString('id-ID') + ' / ' + Number(analysis?.indicators?.ema200 || 0).toLocaleString('id-ID')"></div>
                                <span class="text-[10px] font-semibold"
                                      :class="currentPrice > (analysis?.indicators?.ema200 || 0) ? 'text-up' : 'text-down'"
                                      x-text="currentPrice > (analysis?.indicators?.ema200 || 0) ? 'Diatas EMA 200 (Bullish)' : 'Dibawah EMA 200 (Bearish)'"></span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between p-2 rounded bg-panel border border-theme">
                            <span class="text-muted">Relative Volume (RVOL)</span>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-main" x-text="(analysis?.indicators?.relative_volume || 1) + 'x'"></span>
                                <span class="text-[10px] px-1.5 py-0.2 rounded font-semibold"
                                      :class="(analysis?.indicators?.relative_volume || 1) >= 1.5 ? 'text-up bg-up/10' : 'text-muted bg-main'"
                                      x-text="(analysis?.indicators?.relative_volume || 1) >= 1.5 ? 'Volume Spike' : 'Volume Normal'"></span>
                            </div>
                        </div>

                        <template x-if="analysis && analysis.indicators && analysis.indicators.bollinger">
                            <div class="flex items-center justify-between p-2 rounded bg-panel border border-theme">
                                <span class="text-muted">Bollinger Bands (20, 2)</span>
                                <div class="text-right">
                                    <div class="text-[11px] font-bold text-main" x-text="Number(analysis.indicators.bollinger.upper || 0).toLocaleString('id-ID') + ' - ' + Number(analysis.indicators.bollinger.lower || 0).toLocaleString('id-ID')"></div>
                                    <span class="text-[10px] font-semibold"
                                          :class="analysis.indicators.bollinger.is_squeeze ? 'text-brand' : 'text-muted'"
                                          x-text="analysis.indicators.bollinger.is_squeeze ? 'Pita Menyempit (Squeeze)' : 'Pita Standar'"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Pivot Points & Support Resistance - reactive -->
                <template x-if="analysis && analysis.indicators && analysis.indicators.pivots">
                    <div class="bg-surface border border-theme rounded p-3 space-y-2">
                        <div class="border-b border-theme pb-1.5 font-semibold text-xs text-main">
                            Level Pivot &amp; Support / Resistance Klasik
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs font-mono tabular-nums">
                            <div class="bg-panel p-2 rounded border border-theme">
                                <span class="text-[10px] text-down uppercase block">Resistance 2 (R2)</span>
                                <span class="font-bold text-down block mt-0.5" x-text="Number(analysis.indicators.pivots.r2 || 0).toLocaleString('id-ID')"></span>
                            </div>
                            <div class="bg-panel p-2 rounded border border-theme">
                                <span class="text-[10px] text-down uppercase block">Resistance 1 (R1)</span>
                                <span class="font-bold text-down block mt-0.5" x-text="Number(analysis.indicators.pivots.r1 || 0).toLocaleString('id-ID')"></span>
                            </div>
                            <div class="bg-panel p-2 rounded border border-theme col-span-2">
                                <span class="text-[10px] text-brand uppercase block">Pivot Point Utama (P)</span>
                                <span class="font-bold text-brand block mt-0.5" x-text="Number(analysis.indicators.pivots.pivot || 0).toLocaleString('id-ID')"></span>
                            </div>
                            <div class="bg-panel p-2 rounded border border-theme">
                                <span class="text-[10px] text-up uppercase block">Support 1 (S1)</span>
                                <span class="font-bold text-up block mt-0.5" x-text="Number(analysis.indicators.pivots.s1 || 0).toLocaleString('id-ID')"></span>
                            </div>
                            <div class="bg-panel p-2 rounded border border-theme">
                                <span class="text-[10px] text-up uppercase block">Support 2 (S2)</span>
                                <span class="font-bold text-up block mt-0.5" x-text="Number(analysis.indicators.pivots.s2 || 0).toLocaleString('id-ID')"></span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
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
                <input type="hidden" name="trade_type" value="{{ config('trading.' . ($stock->category ?? 'idx'), 'long_only') === 'long_short' ? (str_contains($analysis['signal_type'], 'BUY') ? 'BUY' : 'SELL') : 'BUY' }}">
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
                    <button type="button" @click="openOrderModal = false" class="btn btn-ghost text-xs">Batal</button>
                    <button type="submit" class="btn btn-primary text-xs">Kirim Order</button>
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
        const urlParams = new URLSearchParams(window.location.search);
        const initialTab = urlParams.get('tab') || 'ringkasan';

        return {
            activeTab: initialTab,
            timeframe: '1H',
            timeframes: [
                { key: '1m', label: '1m' },
                { key: '5m', label: '5m' },
                { key: '15m', label: '15m' },
                { key: '1j', label: '1j' },
                { key: '1H', label: '1H' },
                { key: '1M', label: '1M' },
                { key: '1B', label: '1B' },
                { key: '1T', label: '1T' }
            ],
            chartType: 'candlestick',
            showEMA: true,
            openOrderModal: false,
            viewMode: 'single', // 'single' or 'grid'
            switchingStock: false,
            watchlistItems: [],

            symbol: config.symbol || '',
            stockName: config.name || '',
            stockCategory: config.category || 'idx',
            stockSector: config.sector || 'Umum',
            accuracyRating: Number(config.accuracyRating || 50),
            currentPrice: Number(config.currentPrice || 0),
            dayHigh: Number(config.dayHigh || config.currentPrice || 0),
            dayLow: Number(config.dayLow || config.currentPrice || 0),
            formattedPrice: config.formattedPrice || '',
            changePrice: Number(config.changePrice || 0),
            changePercent: Number(config.changePercent || 0),
            dataSource: config.dataSource || 'delayed',
            stopLoss: Number(config.stopLoss || 0),
            targetPrice: Number(config.targetPrice || 0),
            currency: config.currency || 'IDR',
            isMarketOpen: Boolean(config.isMarketOpen),
            analysis: config.analysis || {},
            bandarmologi: config.bandarmologi || {},
            tvSymbol: config.tvSymbol || ('IDX:' + (config.symbol || '')),
            ob: config.orderbook || { bids: [], offers: [], total_bid_lot: 0, total_offer_lot: 0, bid_pressure_percent: 50, offer_pressure_percent: 50, status: 'Normal' },
            candleData: Array.isArray(config.candles) ? config.candles : [],

            chartInstance: null,
            candleSeries: null,
            volumeSeries: null,
            emaSeries: null,
            resizeObserver: null,

            gridCharts: [],
            gridResizeObserver: null,

            pollTimer: null,
            ohlc: {
                open: '-',
                high: '-',
                low: '-',
                close: '-',
                volume: '-'
            },

            init() {
                this.$watch('activeTab', (val) => {
                    if (val === 'grafik') {
                        this.$nextTick(() => {
                            if (this.viewMode === 'grid') {
                                this.initGridCharts();
                            } else {
                                if (!this.chartInstance) {
                                    this.initDetailChart();
                                } else {
                                    const container = document.getElementById('detailLightweightChartContainer');
                                    if (container) {
                                        this.chartInstance.applyOptions({
                                            width: container.clientWidth,
                                            height: container.clientHeight || 580
                                        });
                                        this.chartInstance.timeScale().fitContent();
                                    }
                                }
                            }
                        });
                    }
                });

                if (this.activeTab === 'grafik') {
                    this.$nextTick(() => {
                        if (this.viewMode === 'grid') {
                            this.initGridCharts();
                        } else {
                            this.initDetailChart();
                        }
                    });
                }

                // Initial watchlist chips load
                this.loadWatchlistChips();

                // Watchlist change listener
                window.addEventListener('watchlist-changed', () => {
                    this.loadWatchlistChips();
                });

                // Periodic live quotes & orderbook polling every 10s only when market open
                if (this.isMarketOpen) {
                    this.pollTimer = setInterval(() => {
                        this.fetchLiveQuote();
                        this.fetchOrderbook();
                    }, 10000);
                }

                // Browser forward/backward navigation via popstate
                window.addEventListener('popstate', (e) => {
                    let targetSymbol = (e.state && e.state.symbol);
                    if (!targetSymbol) {
                        const segments = window.location.pathname.split('/').filter(Boolean);
                        targetSymbol = segments[segments.length - 1];
                    }
                    if (targetSymbol && targetSymbol !== this.symbol) {
                        this.switchStock(targetSymbol, false);
                    }
                });

                // Theme switch listener
                window.addEventListener('theme-changed', (e) => {
                    const isDark = e.detail ? e.detail.isDark : document.documentElement.classList.contains('dark');
                    const themeOptions = {
                        layout: {
                            background: { color: isDark ? '#1E222D' : '#F8F9FD' },
                            textColor: '#787B86'
                        },
                        grid: {
                            vertLines: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' },
                            horzLines: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' }
                        }
                    };

                    if (this.chartInstance) {
                        this.chartInstance.applyOptions(themeOptions);
                    }
                    if (Array.isArray(this.gridCharts)) {
                        this.gridCharts.forEach(item => {
                            if (item && item.chart) {
                                item.chart.applyOptions(themeOptions);
                            }
                        });
                    }
                });

                window.addEventListener('resize', () => {
                    if (this.viewMode === 'single') {
                        const container = document.getElementById('detailLightweightChartContainer');
                        if (this.chartInstance && container && container.clientWidth > 0) {
                            this.chartInstance.applyOptions({
                                width: container.clientWidth
                            });
                        }
                    }
                });
            },

            formatCurrency(val) {
                if (val === undefined || val === null || isNaN(val)) return '-';
                return this.currency === 'IDR'
                    ? 'Rp ' + Number(val).toLocaleString('id-ID')
                    : '$' + Number(val).toFixed(2);
            },

            calcPct(target, base) {
                const t = Number(target);
                const b = Number(base);
                if (!b || isNaN(t) || isNaN(b)) return 0;
                return Math.round(((t - b) / b) * 1000) / 10;
            },

            isHit(type) {
                if (!this.analysis || !this.currentPrice) return false;
                const price = Number(this.currentPrice);
                const high = Math.max(price, Number(this.dayHigh || price));
                const low = Math.min(price, Number(this.dayLow || price));
                if (type === 'tp1' && this.analysis.take_profit_1) {
                    return high >= Number(this.analysis.take_profit_1);
                }
                if (type === 'tp2' && this.analysis.take_profit_2) {
                    return high >= Number(this.analysis.take_profit_2);
                }
                if (type === 'tp3' && this.analysis.take_profit_3) {
                    return high >= Number(this.analysis.take_profit_3);
                }
                if (type === 'sl' && this.analysis.stop_loss) {
                    return low <= Number(this.analysis.stop_loss);
                }
                return false;
            },

            async loadWatchlistChips() {
                try {
                    let symbols = [];
                    if (window.Alpine && window.Alpine.store('watchlist')) {
                        symbols = window.Alpine.store('watchlist').items || [];
                    }
                    if (!symbols || symbols.length === 0) {
                        const rawStorage = localStorage.getItem('sahamvision_watchlist_v1');
                        if (rawStorage) {
                            try { symbols = JSON.parse(rawStorage); } catch (e) {}
                        }
                    }
                    if (!symbols || symbols.length === 0) {
                        symbols = ['BBCA', 'BBRI', 'BMRI', 'TLKM', 'ASII', 'BBNI'];
                    }

                    const symList = symbols.slice(0, 15).join(',');
                    const res = await fetch(`/api/v1/quotes?symbols=${encodeURIComponent(symList)}`);
                    if (!res.ok) return;
                    const json = await res.json();
                    const list = json.data || (Array.isArray(json) ? json : []);
                    if (Array.isArray(list) && list.length > 0) {
                        this.watchlistItems = list.map(item => ({
                            symbol: item.symbol,
                            price: item.price,
                            change_percent: item.change_percent ?? item.pct ?? 0
                        }));
                    }
                } catch (e) {
                    console.error('Failed loading watchlist chips:', e);
                }
            },

            async switchStock(targetSymbol, pushToHistory = true) {
                if (!targetSymbol) return;
                const clean = targetSymbol.toUpperCase().replace('.JK', '');
                if (clean === this.symbol && !pushToHistory) return;

                this.switchingStock = true;
                try {
                    const res = await fetch(`/stocks/${encodeURIComponent(clean)}`, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    if (!res.ok) {
                        window.location.href = `/stocks/${encodeURIComponent(clean)}`;
                        return;
                    }

                    const json = await res.json();
                    if (!json || !json.stock) {
                        window.location.href = `/stocks/${encodeURIComponent(clean)}`;
                        return;
                    }

                    // Smooth state update
                    this.symbol = json.stock.symbol;
                    this.stockName = json.stock.name;
                    this.stockSector = json.stock.sector;
                    this.stockCategory = json.stock.category;
                    this.accuracyRating = Number(json.stock.accuracy_rating || 50);
                    this.currentPrice = Number(json.stock.current_price || 0);
                    this.formattedPrice = json.stock.formatted_price || this.formatCurrency(this.currentPrice);
                    this.changePrice = Number(json.stock.change_price || 0);
                    this.changePercent = Number(json.stock.change_percent || 0);
                    this.dataSource = json.stock.data_source || 'delayed';

                    this.analysis = json.analysis || {};
                    this.bandarmologi = json.bandarmologi || {};
                    this.ob = json.orderbook || { bids: [], offers: [], total_bid_lot: 0, total_offer_lot: 0, bid_pressure_percent: 50, offer_pressure_percent: 50, status: 'Normal' };
                    this.candleData = Array.isArray(json.candle_data) ? json.candle_data : [];
                    this.tvSymbol = json.tv_symbol || ('IDX:' + this.symbol);

                    // Update title
                    document.title = `${this.symbol} - ${this.stockName} | SahamVision Pro`;

                    // Update browser history
                    if (pushToHistory) {
                        window.history.pushState({ symbol: this.symbol }, '', `/stocks/${this.symbol}`);
                    }

                    // Re-render active chart
                    this.$nextTick(() => {
                        if (this.viewMode === 'grid') {
                            this.initGridCharts();
                        } else if (this.activeTab === 'grafik') {
                            this.renderDetailChart();
                        }
                    });

                } catch (e) {
                    console.error('Failed switching stock:', e);
                    window.location.href = `/stocks/${encodeURIComponent(clean)}`;
                } finally {
                    this.switchingStock = false;
                }
            },

            setViewMode(mode) {
                if (this.viewMode === mode) return;
                this.viewMode = mode;
                this.$nextTick(() => {
                    if (mode === 'grid') {
                        this.destroySingleChart();
                        this.initGridCharts();
                    } else {
                        this.destroyGridCharts();
                        this.initDetailChart();
                    }
                });
            },

            destroySingleChart() {
                if (this.resizeObserver) {
                    this.resizeObserver.disconnect();
                    this.resizeObserver = null;
                }
                if (this.chartInstance) {
                    try {
                        this.chartInstance.remove();
                    } catch (e) {}
                    this.chartInstance = null;
                    this.candleSeries = null;
                    this.volumeSeries = null;
                    this.emaSeries = null;
                }
            },

            destroyGridCharts() {
                if (this.gridResizeObserver) {
                    this.gridResizeObserver.disconnect();
                    this.gridResizeObserver = null;
                }
                if (Array.isArray(this.gridCharts)) {
                    this.gridCharts.forEach(item => {
                        try {
                            if (item && item.chart) item.chart.remove();
                        } catch (e) {}
                    });
                }
                this.gridCharts = [];
            },

            prepareCandleData(rawCandles) {
                if (!Array.isArray(rawCandles) || rawCandles.length === 0) return [];
                const seen = new Set();
                const sorted = [];
                for (const c of rawCandles) {
                    if (!c || c.time === undefined || c.time === null) continue;
                    if (!seen.has(c.time)) {
                        seen.add(c.time);
                        sorted.push(c);
                    }
                }
                sorted.sort((a, b) => {
                    if (typeof a.time === 'number' && typeof b.time === 'number') {
                        return a.time - b.time;
                    }
                    return String(a.time).localeCompare(String(b.time));
                });
                return sorted;
            },

            createGridPane(containerId, rawCandles, isBenchmark = false) {
                const container = document.getElementById(containerId);
                if (!container || typeof LightweightCharts === 'undefined') return null;

                container.innerHTML = '';
                const isDark = document.documentElement.classList.contains('dark');
                const width = container.clientWidth || 380;
                const height = container.clientHeight || 270;

                const chart = LightweightCharts.createChart(container, {
                    width: width,
                    height: height,
                    layout: {
                        background: { color: isDark ? '#1E222D' : '#F8F9FD' },
                        textColor: '#787B86',
                        fontSize: 10,
                        fontFamily: 'Inter, sans-serif'
                    },
                    grid: {
                        vertLines: { color: isDark ? 'rgba(42, 46, 57, 0.3)' : 'rgba(224, 227, 235, 0.4)' },
                        horzLines: { color: isDark ? 'rgba(42, 46, 57, 0.3)' : 'rgba(224, 227, 235, 0.4)' }
                    },
                    crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
                    rightPriceScale: { borderColor: isDark ? '#2A2E39' : '#E0E3EB' },
                    timeScale: { borderColor: isDark ? '#2A2E39' : '#E0E3EB', timeVisible: true }
                });

                const sorted = this.prepareCandleData(rawCandles);
                if (sorted.length > 0) {
                    const candleSeries = chart.addCandlestickSeries({
                        upColor: isBenchmark ? '#f59e0b' : '#089981',
                        downColor: isBenchmark ? '#ef4444' : '#F23645',
                        borderUpColor: isBenchmark ? '#f59e0b' : '#089981',
                        borderDownColor: isBenchmark ? '#ef4444' : '#F23645',
                        wickUpColor: isBenchmark ? '#f59e0b' : '#089981',
                        wickDownColor: isBenchmark ? '#ef4444' : '#F23645',
                    });

                    const volData = [];
                    const cData = sorted.map(c => {
                        const open = Number(c.open || 0);
                        const high = Number(c.high || 0);
                        const low = Number(c.low || 0);
                        const close = Number(c.close || 0);
                        const vol = Number(c.volume || 0);
                        volData.push({
                            time: c.time,
                            value: vol,
                            color: close >= open ? 'rgba(8, 153, 129, 0.25)' : 'rgba(242, 54, 69, 0.25)'
                        });
                        return { time: c.time, open, high, low, close };
                    });

                    candleSeries.setData(cData);

                    const volSeries = chart.addHistogramSeries({
                        priceFormat: { type: 'volume' },
                        priceScaleId: '',
                    });
                    volSeries.priceScale().applyOptions({
                        scaleMargins: { top: 0.8, bottom: 0 },
                    });
                    volSeries.setData(volData);

                    chart.timeScale().fitContent();
                }

                return { chart, containerId };
            },

            async initGridCharts() {
                this.destroyGridCharts();
                this.destroySingleChart();

                await this.$nextTick();

                // 1. Pane 1: Stock 1D (Daily)
                let d1Candles = this.candleData;
                if (!d1Candles || d1Candles.length === 0) {
                    try {
                        const res = await fetch(`/api/v1/candles/${this.symbol}?tf=1D`);
                        if (res.ok) {
                            const json = await res.json();
                            d1Candles = json.data || (Array.isArray(json) ? json : []);
                        }
                    } catch (e) {}
                }
                const pane1 = this.createGridPane('gridChart_stock_1d', d1Candles);
                if (pane1) this.gridCharts.push(pane1);

                // 2. Pane 2: Stock 15m (Intraday)
                try {
                    const res = await fetch(`/api/v1/candles/${this.symbol}?tf=15m`);
                    if (res.ok) {
                        const json = await res.json();
                        const c15 = json.data || (Array.isArray(json) ? json : []);
                        const pane2 = this.createGridPane('gridChart_stock_15m', c15);
                        if (pane2) this.gridCharts.push(pane2);
                    }
                } catch (e) {}

                // 3. Pane 3: IHSG Benchmark (^JKSE 1D)
                try {
                    const res = await fetch(`/api/v1/candles/^JKSE?tf=1D`);
                    if (res.ok) {
                        const json = await res.json();
                        const cIhsg = json.data || (Array.isArray(json) ? json : []);
                        const pane3 = this.createGridPane('gridChart_ihsg', cIhsg, true);
                        if (pane3) this.gridCharts.push(pane3);
                    }
                } catch (e) {}

                // 4. Pane 4: Stock 1H (Hourly)
                try {
                    const res = await fetch(`/api/v1/candles/${this.symbol}?tf=1h`);
                    if (res.ok) {
                        const json = await res.json();
                        const c1h = json.data || (Array.isArray(json) ? json : []);
                        const pane4 = this.createGridPane('gridChart_stock_1h', c1h);
                        if (pane4) this.gridCharts.push(pane4);
                    }
                } catch (e) {}

                // Setup ResizeObserver on grid containers
                if (window.ResizeObserver) {
                    this.gridResizeObserver = new ResizeObserver(entries => {
                        for (let entry of entries) {
                            const targetId = entry.target.id;
                            const match = this.gridCharts.find(g => g.containerId === targetId);
                            if (match && match.chart && entry.contentRect.width > 0) {
                                match.chart.applyOptions({
                                    width: entry.contentRect.width,
                                    height: entry.contentRect.height || 270
                                });
                            }
                        }
                    });

                    ['gridChart_stock_1d', 'gridChart_stock_15m', 'gridChart_ihsg', 'gridChart_stock_1h'].forEach(id => {
                        const el = document.getElementById(id);
                        if (el) this.gridResizeObserver.observe(el);
                    });
                }
            },

            updateOhlcDisplay(item) {
                if (!item) return;
                const fmt = (v) => {
                    if (v === undefined || v === null || isNaN(v)) return '-';
                    return this.currency === 'IDR'
                        ? 'Rp ' + Number(v).toLocaleString('id-ID')
                        : '$' + Number(v).toFixed(2);
                };
                this.ohlc.open = fmt(item.open ?? item.value);
                this.ohlc.high = fmt(item.high ?? item.value);
                this.ohlc.low = fmt(item.low ?? item.value);
                this.ohlc.close = fmt(item.close ?? item.value);
                this.ohlc.volume = item.volume !== undefined && item.volume !== null
                    ? Number(item.volume).toLocaleString('id-ID')
                    : '-';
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
                    const res = await fetch(`/api/v1/candles/${this.symbol}?tf=${encodeURIComponent(this.timeframe)}`);
                    if (!res.ok) return;
                    const json = await res.json();
                    const candles = json.data || (Array.isArray(json) ? json : []);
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

                const width = container.clientWidth || 800;
                const height = container.clientHeight || 580;

                this.chartInstance = LightweightCharts.createChart(container, {
                    width: width,
                    height: height,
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

                if (window.ResizeObserver) {
                    this.resizeObserver = new ResizeObserver(entries => {
                        for (let entry of entries) {
                            if (entry.contentRect.width > 0 && this.chartInstance) {
                                this.chartInstance.applyOptions({
                                    width: entry.contentRect.width,
                                    height: entry.contentRect.height || 580
                                });
                            }
                        }
                    });
                    this.resizeObserver.observe(container);
                }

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

                const rawCandles = (Array.isArray(this.candleData) && this.candleData.length > 0)
                    ? this.candleData
                    : [];

                if (rawCandles.length === 0) return;

                // Deduplicate and sort strictly ascending by time
                const seen = new Set();
                const sorted = [];
                for (const c of rawCandles) {
                    if (!c || c.time === undefined || c.time === null) continue;
                    if (!seen.has(c.time)) {
                        seen.add(c.time);
                        sorted.push(c);
                    }
                }

                sorted.sort((a, b) => {
                    if (typeof a.time === 'number' && typeof b.time === 'number') {
                        return a.time - b.time;
                    }
                    return String(a.time).localeCompare(String(b.time));
                });

                const data = [];
                const volData = [];
                const emaData = [];
                let ema = sorted[0] ? Number(sorted[0].close || 0) : 1000;

                sorted.forEach(c => {
                    const open = Number(c.open || 0);
                    const high = Number(c.high || 0);
                    const low = Number(c.low || 0);
                    const close = Number(c.close || 0);
                    const vol = Number(c.volume || 0);

                    data.push({ time: c.time, open, high, low, close });
                    volData.push({
                        time: c.time,
                        value: vol,
                        color: close >= open ? 'rgba(8, 153, 129, 0.25)' : 'rgba(242, 54, 69, 0.25)'
                    });

                    ema = (close * 0.1) + (ema * 0.9);
                    emaData.push({ time: c.time, value: Math.round(ema) });
                });

                // Volume Series
                this.volumeSeries = this.chartInstance.addHistogramSeries({
                    priceFormat: { type: 'volume' },
                    priceScaleId: '',
                });
                this.volumeSeries.priceScale().applyOptions({
                    scaleMargins: { top: 0.8, bottom: 0 },
                });
                this.volumeSeries.setData(volData);

                // Main Price Series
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

                // Optional EMA 20
                if (this.showEMA) {
                    this.emaSeries = this.chartInstance.addLineSeries({
                        color: '#089981',
                        lineWidth: 1.5,
                        lineStyle: LightweightCharts.LineStyle.Dashed
                    });
                    this.emaSeries.setData(emaData);
                }

                // Crosshair OHLC Tracker
                const lastCandle = sorted[sorted.length - 1];
                this.updateOhlcDisplay(lastCandle);

                this.chartInstance.subscribeCrosshairMove((param) => {
                    if (!param || !param.time || !param.seriesData || !this.candleSeries) {
                        this.updateOhlcDisplay(lastCandle);
                        return;
                    }
                    const point = param.seriesData.get(this.candleSeries);
                    if (point) {
                        this.updateOhlcDisplay(point);
                    }
                });

                this.chartInstance.timeScale().fitContent();
            }
        }
    }
</script>
@endpush
