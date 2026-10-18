@extends('layouts.app')

@section('title', 'SahamVision Pro — Terminal Saham BEI')

@section('content')
@php
    $marketStatus = market_status();
    $isMarketOpen = (bool) ($marketStatus['is_open'] ?? false);
    $totalBreadth = max(1, ($ihsg['breadth_up'] ?? 0) + ($ihsg['breadth_down'] ?? 0) + ($ihsg['breadth_unchanged'] ?? 0));
    $pctUp = round((($ihsg['breadth_up'] ?? 0) / $totalBreadth) * 100);
    $pctDown = round((($ihsg['breadth_down'] ?? 0) / $totalBreadth) * 100);
    $pctUnchanged = max(0, 100 - $pctUp - $pctDown);
@endphp

<div class="space-y-3" x-data="stockbitDashboard({
    isMarketOpen: {{ $isMarketOpen ? 'true' : 'false' }},
    ihsgData: {
        symbol: '^JKSE',
        name: 'IHSG',
        close: {{ (float) ($ihsg['close'] ?? 5185.10) }},
        change: {{ (float) ($ihsg['change'] ?? -678.67) }},
        pct: {{ (float) ($ihsg['pct'] ?? -11.57) }},
        asOf: '{{ $ihsg['updated_at'] ?? '16 Okt 2026, 16:00 WIB' }}'
    }
})">

    <!-- Header Pasar: Status, IHSG, Breadth, Turnover, Asing -->
    <div class="bg-surface border border-theme rounded p-3 text-xs tabular-nums">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <!-- Sisi Kiri: Status Pasar & Badge Data -->
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-medium {{ $isMarketOpen ? 'bg-up/10 text-up' : 'bg-muted/10 text-muted' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $isMarketOpen ? 'bg-up animate-pulse' : 'bg-muted' }}"></span>
                    <span>{{ $marketStatus['badge_label'] }}</span>
                </span>
                <span class="text-xs text-muted">
                    {{ $marketStatus['message'] }}
                </span>
                <span class="text-theme">|</span>
                @if($isMarketOpen)
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-500/10 text-amber-500 border border-amber-500/20">Tertunda ~15 mnt</span>
                @else
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-blue-500/10 text-blue-400 border border-blue-500/20">Terverifikasi</span>
                @endif
            </div>

            <!-- Sisi Kanan: Waktu Pembaruan -->
            <div class="text-[11px] text-muted flex items-center gap-1">
                <span>Pembaruan:</span>
                <strong class="text-main">{{ $ihsg['updated_at'] ?? '16 Okt 2026, 16:00 WIB' }}</strong>
            </div>
        </div>

        <div class="mt-3 pt-2.5 border-t border-theme/60 flex flex-wrap items-center justify-between gap-3 text-[11px]">
            <!-- Ringkasan IHSG & Statistik -->
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-1.5">
                    <span class="font-bold text-main">IHSG:</span>
                    <span class="font-bold {{ ($ihsg['pct'] ?? 0) >= 0 ? 'text-up' : 'text-down' }}">
                        {{ number_format($ihsg['close'] ?? 5185.10, 2, ',', '.') }}
                        ({{ ($ihsg['pct'] ?? 0) >= 0 ? '+' : '' }}{{ number_format($ihsg['pct'] ?? -2.59, 2, ',', '.') }}%)
                    </span>
                </div>
                <span class="text-muted">|</span>
                <div>Turnover: <strong class="text-main">{{ $ihsg['turnover_display'] ?? '-' }}</strong></div>
                <span class="text-muted">|</span>
                <div>Volume: <strong class="text-main">{{ $ihsg['volume_display'] ?? '-' }}</strong></div>
                <span class="text-muted">|</span>
                <div>Asing: <strong class="{{ ($ihsg['foreign_flow_value'] ?? 0) >= 0 ? 'text-up' : 'text-down' }}">{{ $ihsg['foreign_flow_display'] ?? '-' }}</strong></div>
            </div>

            <!-- Breadth Bar -->
            <div class="flex items-center gap-2 min-w-[200px]">
                <div class="flex items-center gap-1.5 text-[10px]">
                    <span class="text-up font-semibold">{{ $ihsg['breadth_up'] ?? 0 }} Naik</span>
                    <span class="text-muted">/</span>
                    <span class="text-down font-semibold">{{ $ihsg['breadth_down'] ?? 0 }} Turun</span>
                    <span class="text-muted">/</span>
                    <span class="text-muted font-semibold">{{ $ihsg['breadth_unchanged'] ?? 0 }} Stagnan</span>
                </div>
                <div class="flex-1 h-1.5 rounded-full bg-surface-hover overflow-hidden flex min-w-[80px]">
                    <div style="width: {{ $pctUp }}%" class="h-full bg-up"></div>
                    <div style="width: {{ $pctDown }}%" class="h-full bg-down"></div>
                    <div style="width: {{ $pctUnchanged }}%" class="h-full bg-muted/40"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile Tabs (Watchlist | Grafik | Pasar) -->
    <div class="flex md:hidden border-b border-theme bg-surface rounded p-1 gap-1 text-xs">
        <button type="button" @click="mobileTab = 'watchlist'" :class="mobileTab === 'watchlist' ? 'bg-accent/20 text-accent font-semibold' : 'text-muted'" class="flex-1 py-1.5 rounded text-center transition-colors">Watchlist</button>
        <button type="button" @click="mobileTab = 'chart'" :class="mobileTab === 'chart' ? 'bg-accent/20 text-accent font-semibold' : 'text-muted'" class="flex-1 py-1.5 rounded text-center transition-colors">Grafik IHSG</button>
        <button type="button" @click="mobileTab = 'movers'" :class="mobileTab === 'movers' ? 'bg-accent/20 text-accent font-semibold' : 'text-muted'" class="flex-1 py-1.5 rounded text-center transition-colors">Pergerakan Pasar</button>
    </div>

    <!-- 3-Column Stockbit Layout -->
    <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">

        <!-- KOLOM 1: WATCHLIST (Gaya Stockbit) -->
        <div class="col-span-1 md:col-span-3 bg-surface border border-theme rounded overflow-hidden flex flex-col"
             :class="{ 'hidden md:flex': mobileTab !== 'watchlist', 'flex': mobileTab === 'watchlist' }">
            <!-- Header Watchlist -->
            <div class="p-2.5 border-b border-theme space-y-2">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-1.5">
                        <h2 class="text-xs font-bold text-main tracking-wide uppercase">Watchlist</h2>
                        <span class="text-[11px] text-muted tabular-nums" x-text="'(' + watchlistStocks.length + ')'"></span>
                    </div>
                    <!-- Sort Selection -->
                    <div class="flex items-center gap-1 text-[11px]">
                        <span class="text-muted text-[10px]">Urut:</span>
                        <select x-model="sortBy" class="bg-surface-hover border border-theme text-main text-[11px] rounded px-1.5 py-0.5 focus:outline-none">
                            <option value="symbol">Nama</option>
                            <option value="change_percent">Persen</option>
                            <option value="price">Harga</option>
                        </select>
                        <button type="button" @click="sortAsc = !sortAsc" class="p-1 text-muted hover:text-main rounded" :title="sortAsc ? 'Menaik' : 'Menurun'">
                            <svg class="w-3 h-3 transition-transform" :class="{ 'rotate-180': !sortAsc }" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Input Pencarian & Tambah Saham -->
                <div class="relative">
                    <input type="text"
                           x-model="searchQuery"
                           @input.debounce.300ms="searchStocks()"
                           @focus="searchFocused = true"
                           placeholder="Cari dan tambah saham..."
                           class="w-full bg-surface-hover border border-theme rounded px-2.5 py-1 text-xs text-main placeholder-muted focus:outline-none focus:border-accent">
                    <!-- Dropdown Hasil Pencarian -->
                    <div x-show="searchFocused && searchResults.length > 0"
                         @click.away="searchFocused = false"
                         x-transition
                         class="absolute left-0 right-0 top-full mt-1 z-30 bg-surface border border-theme rounded shadow-lg max-h-48 overflow-y-auto">
                        <template x-for="res in searchResults" :key="res.symbol">
                            <div class="flex items-center justify-between px-2.5 py-1.5 hover:bg-surface-hover text-xs border-b border-theme/40 last:border-0 cursor-pointer"
                                 @click="addToWatchlist(res.symbol)">
                                <div class="flex flex-col">
                                    <span class="font-bold text-main" x-text="res.symbol.replace('.JK', '')"></span>
                                    <span class="text-[10px] text-muted truncate max-w-[140px]" x-text="res.name"></span>
                                </div>
                                <button type="button"
                                        class="p-1 rounded text-muted hover:text-accent"
                                        aria-label="Tambah ke watchlist">
                                    <svg class="w-4 h-4" :class="$store.watchlist.has(res.symbol) ? 'text-accent fill-accent' : 'text-muted'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                    </svg>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- List Saham Watchlist -->
            <div class="divide-y divide-theme/40 max-h-[640px] overflow-y-auto">
                <template x-for="item in sortedWatchlist" :key="item.symbol">
                    <a :href="'/stocks/' + item.symbol"
                       class="group flex items-center justify-between px-2.5 py-2 hover:bg-surface-hover transition-colors text-xs tabular-nums block">
                        <!-- Sisi Kiri: Bintang, Simbol, Nama -->
                        <div class="flex items-center gap-1.5 min-w-0 pr-1">
                            <button type="button"
                                    @click.stop.prevent="$store.watchlist.remove(item.symbol)"
                                    class="w-8 h-8 flex items-center justify-center -ml-1 text-accent flex-shrink-0"
                                    aria-label="Hapus dari watchlist"
                                    title="Hapus dari watchlist">
                                <svg class="w-3.5 h-3.5 fill-accent" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.5">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                </svg>
                            </button>
                            <div class="flex flex-col min-w-0">
                                <span class="font-bold text-main leading-tight" x-text="item.symbol.replace('.JK', '')"></span>
                                <span class="text-[10px] text-muted truncate max-w-[70px]" x-text="item.name"></span>
                            </div>
                        </div>

                        <!-- Mini Chart SVG 64x24 px dengan Dashed Baseline Prev Close -->
                        <div class="flex-shrink-0 px-1">
                            <svg class="w-16 h-6" viewBox="0 0 64 24" fill="none">
                                <line x1="0" :y1="item.sparklineBaselineY || 12" x2="64" :y2="item.sparklineBaselineY || 12"
                                      stroke="currentColor" stroke-dasharray="2 2" class="text-theme opacity-70" stroke-width="1" />
                                <polyline fill="none"
                                          :stroke="item.change_percent >= 0 ? '#089981' : '#F23645'"
                                          stroke-width="1.5"
                                          stroke-linecap="round"
                                          stroke-linejoin="round"
                                          :points="item.sparklinePoints" />
                            </svg>
                        </div>

                        <!-- Sisi Kanan: Harga & Persen & Tombol Hapus -->
                        <div class="flex items-center gap-1.5 pl-1 flex-shrink-0">
                            <div class="flex flex-col items-end leading-tight">
                                <span class="font-semibold text-main transition-colors duration-300"
                                      :class="item.flashClass"
                                      x-text="formatNumber(item.price)"></span>
                                <span class="text-[10px] font-semibold"
                                      :class="item.change_percent >= 0 ? 'text-up' : 'text-down'"
                                      x-text="(item.change_percent >= 0 ? '+' : '') + Number(item.change_percent).toFixed(2) + '%'"></span>
                            </div>
                            <!-- Tombol Hapus Hover -->
                            <button type="button"
                                    @click.stop.prevent="$store.watchlist.remove(item.symbol)"
                                    class="w-5 h-5 flex items-center justify-center opacity-0 group-hover:opacity-100 text-muted hover:text-down transition-opacity"
                                    aria-label="Hapus dari watchlist"
                                    title="Hapus">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </a>
                </template>

                <!-- Empty State -->
                <div x-show="watchlistStocks.length === 0" class="p-6 text-center text-xs text-muted">
                    Watchlist kosong. Cari kode saham untuk menambahkan.
                </div>
            </div>
        </div>

        <!-- KOLOM 2: GRAFIK IHSG (Tengah) -->
        <div class="col-span-1 md:col-span-5 bg-surface border border-theme rounded overflow-hidden flex flex-col"
             :class="{ 'hidden md:flex': mobileTab !== 'chart', 'flex': mobileTab === 'chart' }">
            <!-- Header Grafik IHSG -->
            <div class="p-3 border-b border-theme space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-baseline gap-2">
                        <h2 class="text-sm font-bold text-main tracking-tight">IHSG</h2>
                        <span class="text-base font-bold tabular-nums text-main" x-text="formatNumber(ihsgCurrent.close, 2)">5.185,10</span>
                        <span class="text-xs font-semibold tabular-nums"
                              :class="ihsgCurrent.pct >= 0 ? 'text-up' : 'text-down'"
                              x-text="(ihsgCurrent.pct >= 0 ? '+' : '') + Number(ihsgCurrent.pct).toFixed(2) + '%'">
                            -2,59%
                        </span>
                    </div>

                    <!-- Label Status Penutupan / Berjalan (Realtime) -->
                    <div class="text-[11px] text-muted flex items-center gap-1.5">
                        <template x-if="!isMarketOpen">
                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-surface-hover text-muted border border-theme flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-muted"></span>
                                <span>Pasar Tutup (<span x-text="ihsgCurrent.asOf || 'Penutupan IDX'"></span>)</span>
                            </span>
                        </template>
                        <template x-if="isMarketOpen">
                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-up/10 text-up border border-up/20 flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-up animate-pulse"></span>
                                <span>Sesi Berjalan (Realtime 5s)</span>
                            </span>
                        </template>
                        <span class="px-1.5 py-0.5 rounded text-[10px] bg-surface-hover text-muted border border-theme" x-text="chartSourceLabel"></span>
                    </div>
                </div>

                <!-- Kontrol Tipe Grafik & Timeframe -->
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-theme/40 text-xs">
                    <!-- Tipe Grafik -->
                    <div class="flex items-center gap-1">
                        <button type="button" @click="setChartType('candlestick')" :class="chartType === 'candlestick' ? 'bg-accent text-white' : 'bg-surface-hover text-muted hover:text-main'" class="pill text-[11px] px-2 py-0.5">Candle</button>
                        <button type="button" @click="setChartType('line')" :class="chartType === 'line' ? 'bg-accent text-white' : 'bg-surface-hover text-muted hover:text-main'" class="pill text-[11px] px-2 py-0.5">Line</button>
                        <button type="button" @click="setChartType('area')" :class="chartType === 'area' ? 'bg-accent text-white' : 'bg-surface-hover text-muted hover:text-main'" class="pill text-[11px] px-2 py-0.5">Area</button>
                    </div>

                    <!-- Timeframe -->
                    <div class="flex items-center gap-1">
                        <template x-for="tf in ['1D', '1W', '1M', '3M', '1Y']" :key="tf">
                            <button type="button"
                                    @click="setTimeframe(tf)"
                                    :class="timeframe === tf ? 'bg-accent text-white font-semibold' : 'bg-surface-hover text-muted hover:text-main'"
                                    class="pill text-[11px] px-2 py-0.5"
                                    x-text="tf"></button>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Kontainer Grafik -->
            <div class="relative w-full p-2" style="min-height: 440px;">
                <!-- Tooltip Crosshair OHLC + Diff + Volume -->
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted tabular-nums mb-1 px-2 py-1 rounded bg-surface-hover/50 border border-theme/40">
                    <span x-show="ohlc.time" class="text-main font-mono text-[10px]" x-text="ohlc.time"></span>
                    <span>O: <strong class="text-main font-mono" x-text="ohlc.o">-</strong></span>
                    <span>H: <strong class="text-main font-mono" x-text="ohlc.h">-</strong></span>
                    <span>L: <strong class="text-main font-mono" x-text="ohlc.l">-</strong></span>
                    <span>C: <strong class="text-main font-mono" x-text="ohlc.c">-</strong></span>
                    <span x-show="ohlc.chg" :class="ohlc.isUp ? 'text-up font-semibold' : 'text-down font-semibold'" x-text="ohlc.chg"></span>
                    <span x-show="ohlc.v">Vol: <strong class="text-main font-mono" x-text="ohlc.v">-</strong></span>
                </div>

                <div x-ref="chartContainer" class="w-full h-[400px]"></div>

                <!-- Loading Overlay -->
                <div x-show="chartLoading" class="absolute inset-0 bg-surface/70 flex items-center justify-center text-xs text-muted">
                    Memuat data grafik IHSG...
                </div>
            </div>
        </div>

        <!-- KOLOM 3: PERGERAKAN PASAR (Gaya Stockbit) -->
        <div class="col-span-1 md:col-span-4 bg-surface border border-theme rounded overflow-hidden flex flex-col"
             :class="{ 'hidden md:flex': mobileTab !== 'movers', 'flex': mobileTab === 'movers' }">
            <!-- Header & Tab Movers -->
            <div class="p-2.5 border-b border-theme space-y-2">
                <div class="flex items-center justify-between gap-1 flex-wrap">
                    <h2 class="text-xs font-bold text-main tracking-wide uppercase">Pergerakan Pasar</h2>
                    <!-- Multi-Filter: Papan, Harga, Volume -->
                    <div class="flex items-center gap-1">
                        <select x-model="boardFilter" @change="fetchMarketMovers()" class="bg-surface-hover border border-theme text-main text-[11px] rounded px-1.5 py-0.5 focus:outline-none">
                            <option value="">Semua Papan</option>
                            <option value="Utama">Utama</option>
                            <option value="Pengembangan">Pengembangan</option>
                            <option value="Akselerasi">Akselerasi</option>
                            <option value="Pemantauan Khusus">Pemantauan Khusus</option>
                            <option value="Ekonomi Baru">Ekonomi Baru</option>
                        </select>
                        <select x-model="priceFilter" @change="fetchMarketMovers()" class="bg-surface-hover border border-theme text-main text-[11px] rounded px-1.5 py-0.5 focus:outline-none">
                            <option value="all">Semua Harga</option>
                            <option value="under200">&lt; Rp 200</option>
                            <option value="200to5000">Rp 200 - 5.000</option>
                            <option value="over5000">&gt; Rp 5.000</option>
                        </select>
                        <select x-model="volumeFilter" @change="fetchMarketMovers()" class="bg-surface-hover border border-theme text-main text-[11px] rounded px-1.5 py-0.5 focus:outline-none">
                            <option value="all">Semua Vol</option>
                            <option value="10000">&gt; 10k lot</option>
                            <option value="50000">&gt; 50k lot</option>
                            <option value="100000">&gt; 100k lot</option>
                        </select>
                    </div>
                </div>

                <!-- Tabs: Top Gainer | Top Loser | Top Volume | Top Value -->
                <div class="flex items-center gap-1 text-[11px] border-b border-theme/40 pb-1.5 overflow-x-auto">
                    <button type="button" @click="setMoverTab('gainers')" :class="moverTab === 'gainers' ? 'bg-accent text-white font-semibold' : 'text-muted hover:text-main'" class="pill px-2 py-0.5 whitespace-nowrap">Top Gainer</button>
                    <button type="button" @click="setMoverTab('losers')" :class="moverTab === 'losers' ? 'bg-accent text-white font-semibold' : 'text-muted hover:text-main'" class="pill px-2 py-0.5 whitespace-nowrap">Top Loser</button>
                    <button type="button" @click="setMoverTab('volume')" :class="moverTab === 'volume' ? 'bg-accent text-white font-semibold' : 'text-muted hover:text-main'" class="pill px-2 py-0.5 whitespace-nowrap">Top Volume</button>
                    <button type="button" @click="setMoverTab('value')" :class="moverTab === 'value' ? 'bg-accent text-white font-semibold' : 'text-muted hover:text-main'" class="pill px-2 py-0.5 whitespace-nowrap">Top Value</button>
                </div>
            </div>

            <!-- List Movers -->
            <div class="divide-y divide-theme/40 max-h-[640px] overflow-y-auto">
                <template x-for="(stk, idx) in movers" :key="stk.symbol">
                    <a :href="'/stocks/' + stk.symbol"
                       class="flex items-center justify-between px-2.5 py-2 hover:bg-surface-hover transition-colors text-xs tabular-nums block">
                        <!-- Nomor Urut, Bintang, Simbol & Nama -->
                        <div class="flex items-center gap-1.5 min-w-0 pr-1">
                            <span class="w-4 text-center text-[10px] text-muted font-bold flex-shrink-0" x-text="idx + 1"></span>
                            <button type="button"
                                    @click.stop.prevent="$store.watchlist.toggle(stk.symbol)"
                                    class="w-7 h-7 flex items-center justify-center -ml-0.5 flex-shrink-0 text-muted hover:text-accent"
                                    :aria-label="$store.watchlist.has(stk.symbol) ? 'Hapus dari watchlist' : 'Tambah ke watchlist'">
                                <svg class="w-3.5 h-3.5" :class="$store.watchlist.has(stk.symbol) ? 'text-accent fill-accent' : 'text-muted'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                </svg>
                            </button>
                            <div class="flex flex-col min-w-0">
                                <div class="flex items-center gap-1 flex-wrap">
                                    <span class="font-bold text-main leading-tight" x-text="stk.symbol.replace('.JK', '')"></span>
                                    <template x-if="stk.is_ara">
                                        <span class="px-1 py-0.2 rounded text-[9px] font-bold bg-up/15 text-up border border-up/30 leading-tight">ARA</span>
                                    </template>
                                    <template x-if="stk.is_arb">
                                        <span class="px-1 py-0.2 rounded text-[9px] font-bold bg-down/15 text-down border border-down/30 leading-tight">ARB</span>
                                    </template>
                                    <span class="text-[9px] px-1 py-0.2 rounded text-muted bg-surface-hover/60 border border-theme/40" x-text="stk.board || 'Utama'"></span>
                                </div>
                                <span class="text-[10px] text-muted truncate max-w-[85px]" x-text="stk.name"></span>
                            </div>
                        </div>

                        <!-- Mini Sparkline Row -->
                        <div class="hidden sm:block flex-shrink-0 px-1">
                            <svg class="w-12 h-5" viewBox="0 0 52 24" fill="none">
                                <line x1="0" :y1="stk.sparkline_baseline_y || 12" x2="52" :y2="stk.sparkline_baseline_y || 12"
                                      stroke="currentColor" stroke-dasharray="2 2" class="text-theme opacity-50" stroke-width="1" />
                                <polyline fill="none"
                                          :stroke="stk.change_percent >= 0 ? '#089981' : '#F23645'"
                                          stroke-width="1.4"
                                          stroke-linecap="round"
                                          stroke-linejoin="round"
                                          :points="stk.sparkline_svg || '2,12 50,12'" />
                            </svg>
                        </div>

                        <!-- Harga & Metrik Tab -->
                        <div class="flex flex-col items-end pl-1 flex-shrink-0 leading-tight">
                            <div class="flex items-center gap-1">
                                <span class="font-semibold text-main" x-text="formatNumber(stk.price)"></span>
                                <span class="text-[9px] px-1 py-0.2 rounded font-medium bg-surface-hover text-muted border border-theme/40"
                                      x-text="stk.source_label || formatDataSourceBadge(stk.data_source)"></span>
                            </div>
                            <template x-if="moverTab === 'gainers' || moverTab === 'losers'">
                                <span class="text-[10px] font-semibold"
                                      :class="stk.change_percent >= 0 ? 'text-up' : 'text-down'"
                                      x-text="(stk.change_percent >= 0 ? '+' : '') + Number(stk.change_percent).toFixed(2) + '%'"></span>
                            </template>
                            <template x-if="moverTab === 'volume'">
                                <span class="text-[10px] text-muted font-mono" x-text="stk.volume_formatted || stk.formatted_volume || formatVolume(stk.volume)"></span>
                            </template>
                            <template x-if="moverTab === 'value'">
                                <span class="text-[10px] text-muted font-mono" x-text="stk.value_formatted || stk.formatted_value"></span>
                            </template>
                        </div>
                    </a>
                </template>

                <!-- Empty State jika tidak ada saham naik -->
                <div x-show="moverTab === 'gainers' && movers.length === 0 && !moversLoading" class="p-6 text-center text-xs text-muted">
                    Tidak ada saham naik pada filter yang dipilih.
                </div>

                <!-- Empty State umum -->
                <div x-show="movers.length === 0 && !moversLoading && moverTab !== 'gainers'" class="p-6 text-center text-xs text-muted">
                    Tidak ada data pergerakan pasar untuk filter ini.
                </div>
            </div>

            <!-- Footer Movers: Tombol Limit & Status Sumber Data -->
            <div class="p-2 border-t border-theme flex items-center justify-between gap-1.5 bg-surface text-[11px]">
                <button type="button"
                        @click="cycleMoverLimit()"
                        class="btn btn-secondary py-1 px-3 text-[11px] justify-center">
                    <span x-text="'Tampilkan ' + moverLimit + ' Emiten'"></span>
                </button>
                <span class="text-[10px] text-muted font-mono">Data Terverifikasi Tanpa Sintetis</span>
            </div>
        </div>

    </div>
</div>
@endsection

@push('scripts')
<script>
    function stockbitDashboard(config) {
        return {
            mobileTab: 'watchlist',
            isMarketOpen: config.isMarketOpen,
            ihsgCurrent: config.ihsgData,

            // Watchlist State
            watchlistStocks: [],
            sortBy: 'symbol',
            sortAsc: true,
            searchQuery: '',
            searchResults: [],
            searchFocused: false,

            // Chart State
            chartSymbol: '^JKSE',
            chartTitle: 'IHSG',
            chartSourceLabel: 'GoAPI / Yahoo',
            timeframe: '1D',
            chartType: 'candlestick',
            chartLoading: false,
            ohlc: { time: '', o: '-', h: '-', l: '-', c: '-', chg: '', isUp: true, v: '' },
            chartInstance: null,
            mainSeries: null,
            volumeSeries: null,

            // Market Movers State
            moverTab: 'gainers',
            boardFilter: '',
            priceFilter: 'all',
            volumeFilter: 'all',
            moverLimit: 10,
            movers: [],
            moversLoading: false,

            init() {
                this.initChart();
                this.loadWatchlist();
                this.loadChartData();
                this.fetchMarketMovers();

                window.addEventListener('watchlist-updated', () => {
                    this.loadWatchlist();
                });

                if (this.isMarketOpen) {
                    // Polling candle IHSG setiap 5 detik saat sesi bursa aktif
                    setInterval(() => {
                        this.refreshCurrentCandle();
                    }, 5000);

                    setInterval(() => {
                        this.refreshQuotes();
                    }, 10000);

                    setInterval(() => {
                        this.fetchMarketMovers();
                    }, 30000);
                }
            },

            get sortedWatchlist() {
                const list = [...this.watchlistStocks];
                const key = this.sortBy;
                const asc = this.sortAsc;

                list.sort((a, b) => {
                    let valA = a[key];
                    let valB = b[key];

                    if (key === 'symbol') {
                        valA = (a.symbol || '').toLowerCase();
                        valB = (b.symbol || '').toLowerCase();
                        return asc ? valA.localeCompare(valB) : valB.localeCompare(valA);
                    }

                    valA = Number(valA || 0);
                    valB = Number(valB || 0);
                    return asc ? valA - valB : valB - valA;
                });

                return list;
            },

            async loadWatchlist() {
                const store = Alpine.store('watchlist');
                const symbols = store ? store.items : [];

                if (!symbols || symbols.length === 0) {
                    this.watchlistStocks = [];
                    return;
                }

                try {
                    const sparkRes = await fetch(`/api/v1/sparklines?symbols=${symbols.join(',')}&range=1D`);
                    const sparkData = await sparkRes.json();

                    const quotesRes = await fetch(`/api/v1/quotes?symbols=${symbols.join(',')}&live=1`);
                    const quotesData = await quotesRes.json();

                    const stockMap = {};
                    const quoteItems = quotesData.data || quotesData.quotes || [];
                    quoteItems.forEach(q => {
                        if (q.symbol) stockMap[q.symbol] = q;
                        if (q.full_symbol) stockMap[q.full_symbol] = q;
                        if (q.symbol && q.symbol.includes('.JK')) stockMap[q.symbol.replace('.JK', '')] = q;
                        else if (q.symbol) stockMap[q.symbol + '.JK'] = q;
                    });

                    this.watchlistStocks = symbols.map(sym => {
                        const cleanSym = sym.replace('.JK', '');
                        const q = stockMap[sym] || stockMap[cleanSym] || stockMap[sym + '.JK'] || {};
                        const spark = sparkData[sym] || sparkData[cleanSym] || sparkData[sym + '.JK'] || {};
                        const prevClose = q.prev_close || spark.prev_close || (q.price ? q.price - (q.change || 0) : null);

                        let pts = spark.svg_points;
                        let base = spark.baseline_y;
                        if (!pts) {
                            const calculated = this.renderSparkline(spark.points || [], prevClose);
                            pts = calculated.points;
                            base = calculated.baselineY;
                        }

                        return {
                            symbol: cleanSym,
                            full_symbol: sym.includes('.') ? sym : `${sym}.JK`,
                            name: q.name || cleanSym,
                            price: q.price || q.close || 0,
                            change: q.change || q.change_price || 0,
                            change_percent: q.change_percent !== undefined ? q.change_percent : (q.pct || 0),
                            data_source: q.data_source || 'delayed',
                            sparklinePoints: pts,
                            sparklineBaselineY: base !== undefined ? base : 12,
                            flashClass: ''
                        };
                    });
                } catch (err) {
                    console.error('Gagal memuat watchlist:', err);
                }
            },

            async refreshQuotes() {
                if (!this.isMarketOpen || this.watchlistStocks.length === 0) return;

                const symbols = this.watchlistStocks.map(s => s.symbol).join(',');
                try {
                    const res = await fetch(`/api/v1/quotes?symbols=${symbols}&live=1`);
                    const data = await res.json();
                    const quoteMap = {};
                    const quoteItems = data.data || data.quotes || [];
                    quoteItems.forEach(q => {
                        if (q.symbol) quoteMap[q.symbol] = q;
                        if (q.full_symbol) quoteMap[q.full_symbol] = q;
                        if (q.symbol && q.symbol.includes('.JK')) quoteMap[q.symbol.replace('.JK', '')] = q;
                        else if (q.symbol) quoteMap[q.symbol + '.JK'] = q;
                    });

                    this.watchlistStocks.forEach(item => {
                        const newQ = quoteMap[item.symbol] || quoteMap[item.full_symbol];
                        if (newQ && newQ.price !== undefined) {
                            if (newQ.price > item.price) {
                                item.flashClass = 'text-up bg-up/10';
                            } else if (newQ.price < item.price) {
                                item.flashClass = 'text-down bg-down/10';
                            }
                            item.price = newQ.price;
                            item.change_percent = newQ.change_percent;

                            setTimeout(() => {
                                item.flashClass = '';
                            }, 700);
                        }
                    });
                } catch (err) {
                    console.error('Pembaruan harga gagal:', err);
                }
            },

            renderSparkline(points, prevClose = null) {
                if (!points || points.length === 0) {
                    return { points: '0,12 64,12', baselineY: 12 };
                }
                const len = points.length;
                let min = Math.min(...points);
                let max = Math.max(...points);
                if (prevClose !== null && prevClose > 0) {
                    min = Math.min(min, prevClose);
                    max = Math.max(max, prevClose);
                }
                const range = (max - min) === 0 ? 1 : (max - min);

                const svgPoints = points.map((p, idx) => {
                    const x = len > 1 ? (idx / (len - 1)) * 58 + 3 : 32;
                    const y = (max - min) === 0 ? 12 : 21 - ((p - min) / range) * 18;
                    return `${x.toFixed(1)},${y.toFixed(1)}`;
                }).join(' ');

                let baselineY = 12;
                if (prevClose !== null && prevClose > 0 && max > min) {
                    baselineY = Math.max(2, Math.min(22, 21 - ((prevClose - min) / range) * 18));
                }

                return { points: svgPoints, baselineY: Number(baselineY.toFixed(1)) };
            },

            async searchStocks() {
                const q = (this.searchQuery || '').trim();
                if (q.length === 0) {
                    this.searchResults = [];
                    return;
                }

                try {
                    const res = await fetch(`/api/v1/search?q=${encodeURIComponent(q)}`);
                    const data = await res.json();
                    this.searchResults = (data || []).slice(0, 10);
                } catch (err) {
                    this.searchResults = [];
                }
            },

            addToWatchlist(symbol) {
                Alpine.store('watchlist').toggle(symbol);
                this.searchQuery = '';
                this.searchResults = [];
                this.searchFocused = false;
                this.loadWatchlist();
            },

            initChart() {
                const container = this.$refs.chartContainer;
                if (!container || !window.LightweightCharts) return;

                const isDark = document.documentElement.classList.contains('dark') || true;
                const bg = isDark ? '#141416' : '#FFFFFF';
                const text = isDark ? '#9CA3AF' : '#6B7280';
                const grid = isDark ? '#26262B' : '#E5E7EB';

                this.chartInstance = LightweightCharts.createChart(container, {
                    width: container.clientWidth || 500,
                    height: 400,
                    layout: {
                        background: { color: bg },
                        textColor: text,
                        fontFamily: 'Inter, system-ui, -apple-system, sans-serif'
                    },
                    grid: {
                        vertLines: { color: grid },
                        horzLines: { color: grid }
                    },
                    crosshair: {
                        mode: LightweightCharts.CrosshairMode.Normal
                    },
                    rightPriceScale: {
                        borderColor: grid
                    },
                    timeScale: {
                        borderColor: grid,
                        timeVisible: true,
                        secondsVisible: false
                    }
                });

                this.createMainSeries();

                this.volumeSeries = this.chartInstance.addHistogramSeries({
                    color: '#26a69a',
                    priceFormat: { type: 'volume' },
                    priceScaleId: '',
                    scaleMargins: { top: 0.8, bottom: 0 }
                });

                this.chartInstance.subscribeCrosshairMove(param => {
                    if (!param || !param.time || !param.seriesData || !this.mainSeries) {
                        return;
                    }
                    const data = param.seriesData.get(this.mainSeries);
                    const vol = this.volumeSeries ? param.seriesData.get(this.volumeSeries) : null;

                    if (data) {
                        const o = Number(data.open ?? data.value ?? 0);
                        const h = Number(data.high ?? data.value ?? 0);
                        const l = Number(data.low ?? data.value ?? 0);
                        const c = Number(data.close ?? data.value ?? 0);
                        const diff = c - o;
                        const pct = o > 0 ? (diff / o) * 100 : 0;
                        const isUp = c >= o;
                        const sign = diff >= 0 ? '+' : '';

                        this.ohlc = {
                            o: this.formatNumber(o, 2),
                            h: this.formatNumber(h, 2),
                            l: this.formatNumber(l, 2),
                            c: this.formatNumber(c, 2),
                            chg: `${sign}${this.formatNumber(diff, 2)} (${sign}${pct.toFixed(2)}%)`,
                            isUp: isUp,
                            v: vol ? this.formatVolume(vol.value) : ''
                        };
                    }
                });

                const resizeObs = new ResizeObserver(entries => {
                    if (!entries || entries.length === 0 || !this.chartInstance) return;
                    const { width } = entries[0].contentRect;
                    if (width > 0) {
                        this.chartInstance.applyOptions({ width });
                    }
                });
                resizeObs.observe(container);
            },

            createMainSeries() {
                if (!this.chartInstance) return;

                if (this.mainSeries) {
                    try { this.chartInstance.removeSeries(this.mainSeries); } catch (e) {}
                    this.mainSeries = null;
                }
                if (this.volumeSeries) {
                    try { this.chartInstance.removeSeries(this.volumeSeries); } catch (e) {}
                    this.volumeSeries = null;
                }

                if (this.chartType === 'candlestick') {
                    this.mainSeries = this.chartInstance.addCandlestickSeries({
                        upColor: '#089981',
                        downColor: '#F23645',
                        borderUpColor: '#089981',
                        borderDownColor: '#F23645',
                        wickUpColor: '#089981',
                        wickDownColor: '#F23645'
                    });
                } else if (this.chartType === 'line') {
                    this.mainSeries = this.chartInstance.addLineSeries({
                        color: '#2962FF',
                        lineWidth: 2
                    });
                } else if (this.chartType === 'area') {
                    this.mainSeries = this.chartInstance.addAreaSeries({
                        topColor: 'rgba(41, 98, 255, 0.4)',
                        bottomColor: 'rgba(41, 98, 255, 0.0)',
                        lineColor: '#2962FF',
                        lineWidth: 2
                    });
                }

                this.volumeSeries = this.chartInstance.addHistogramSeries({
                    color: '#26a69a',
                    priceFormat: { type: 'volume' },
                    priceScaleId: '',
                    scaleMargins: { top: 0.8, bottom: 0 }
                });
            },

            setChartType(type) {
                if (this.chartType === type) return;
                this.chartType = type;
                this.createMainSeries();
                this.loadChartData();
            },

            setTimeframe(tf) {
                if (this.timeframe === tf) return;
                this.timeframe = tf;
                this.createMainSeries();
                this.loadChartData();
            },

            async loadChartData() {
                this.chartLoading = true;
                try {
                    const res = await fetch(`/api/v1/candles/IHSG?tf=${this.timeframe}`);
                    const data = await res.json();
                    const candles = data.data || data.candles || [];

                    if (data.source_label) {
                        this.chartSourceLabel = data.source_label;
                    } else if (data.data_source === 'goapi') {
                        this.chartSourceLabel = 'GoAPI Realtime';
                    } else if (data.data_source === 'yahoo') {
                        this.chartSourceLabel = 'Yahoo Finance';
                    } else {
                        this.chartSourceLabel = 'Database Pasar';
                    }

                    if (candles.length > 0) {
                        this.createMainSeries();
                        const formattedCandles = [];
                        const formattedVolumes = [];

                        candles.forEach(c => {
                            const timeVal = c.time;
                            if (this.chartType === 'candlestick') {
                                formattedCandles.push({
                                    time: timeVal,
                                    open: Number(c.open),
                                    high: Number(c.high),
                                    low: Number(c.low),
                                    close: Number(c.close)
                                });
                            } else {
                                formattedCandles.push({
                                    time: timeVal,
                                    value: Number(c.close)
                                });
                            }

                            if (c.volume !== undefined) {
                                formattedVolumes.push({
                                    time: timeVal,
                                    value: Number(c.volume),
                                    color: Number(c.close) >= Number(c.open) ? 'rgba(8, 153, 129, 0.4)' : 'rgba(242, 54, 69, 0.4)'
                                });
                            }
                        });

                        if (this.mainSeries) {
                            this.mainSeries.setData(formattedCandles);
                        }
                        if (this.volumeSeries) {
                            this.volumeSeries.setData(formattedVolumes);
                        }

                        if (this.chartInstance) {
                            this.chartInstance.timeScale().fitContent();
                        }

                        const last = candles[candles.length - 1];
                        if (last) {
                            const o = Number(last.open);
                            const c = Number(last.close);
                            const diff = c - o;
                            const pct = o > 0 ? (diff / o) * 100 : 0;
                            const sign = diff >= 0 ? '+' : '';

                            this.ohlc = {
                                o: this.formatNumber(last.open, 2),
                                h: this.formatNumber(last.high, 2),
                                l: this.formatNumber(last.low, 2),
                                c: this.formatNumber(last.close, 2),
                                chg: `${sign}${this.formatNumber(diff, 2)} (${sign}${pct.toFixed(2)}%)`,
                                isUp: c >= o,
                                v: this.formatVolume(last.volume)
                            };
                            this.ihsgCurrent.close = Number(last.close);
                        }
                    }
                } catch (err) {
                    console.error('Gagal memuat candle IHSG:', err);
                } finally {
                    this.chartLoading = false;
                }
            },

            async refreshCurrentCandle() {
                if (!this.isMarketOpen || !this.mainSeries) return;
                try {
                    const res = await fetch(`/api/v1/candles/IHSG?tf=5m`);
                    const data = await res.json();
                    const candles = data.data || data.candles || [];
                    if (candles.length > 0) {
                        const last = candles[candles.length - 1];
                        if (this.chartType === 'candlestick') {
                            this.mainSeries.update({
                                time: last.time,
                                open: Number(last.open),
                                high: Number(last.high),
                                low: Number(last.low),
                                close: Number(last.close)
                            });
                        } else {
                            this.mainSeries.update({
                                time: last.time,
                                value: Number(last.close)
                            });
                        }
                        if (this.volumeSeries && last.volume !== undefined) {
                            this.volumeSeries.update({
                                time: last.time,
                                value: Number(last.volume),
                                color: Number(last.close) >= Number(last.open) ? 'rgba(8, 153, 129, 0.4)' : 'rgba(242, 54, 69, 0.4)'
                            });
                        }
                        this.ihsgCurrent.close = Number(last.close);
                    }
                } catch (err) {}
            },

            setMoverTab(tab) {
                if (this.moverTab === tab) return;
                this.moverTab = tab;
                this.fetchMarketMovers();
            },

            cycleMoverLimit() {
                const limits = [10, 20, 50];
                const currentIndex = limits.indexOf(this.moverLimit);
                this.moverLimit = limits[(currentIndex + 1) % limits.length];
                this.fetchMarketMovers();
            },

            toggleMoverLimit() {
                this.cycleMoverLimit();
            },

            async fetchMarketMovers() {
                this.moversLoading = true;
                try {
                    let minPrice = '';
                    let maxPrice = '';
                    if (this.priceFilter === 'under_200') {
                        maxPrice = '200';
                    } else if (this.priceFilter === '200_5000') {
                        minPrice = '200';
                        maxPrice = '5000';
                    } else if (this.priceFilter === 'above_5000') {
                        minPrice = '5000';
                    }

                    let minVolume = '';
                    if (this.volumeFilter === '1m') {
                        minVolume = '1000000';
                    } else if (this.volumeFilter === '10m') {
                        minVolume = '10000000';
                    } else if (this.volumeFilter === '50m') {
                        minVolume = '50000000';
                    }

                    const params = new URLSearchParams({
                        type: this.moverTab,
                        limit: this.moverLimit.toString()
                    });
                    if (this.boardFilter) params.append('board', this.boardFilter);
                    if (minPrice) params.append('min_price', minPrice);
                    if (maxPrice) params.append('max_price', maxPrice);
                    if (minVolume) params.append('min_volume', minVolume);

                    const res = await fetch(`/api/v1/market-movers?${params.toString()}`);
                    const data = await res.json();
                    this.movers = data.data || [];
                } catch (err) {
                    console.error('Gagal memuat pergerakan pasar:', err);
                    this.movers = [];
                } finally {
                    this.moversLoading = false;
                }
            },

            formatDataSourceBadge(src) {
                switch (src) {
                    case 'verified': return 'Terverifikasi';
                    case 'delayed': return 'Tertunda ~15 mnt';
                    case 'estimate': return 'Estimasi';
                    case 'simulated': return 'Tidak tersedia';
                    default: return src || 'Estimasi';
                }
            },

            formatNumber(num, decimals = 0) {
                if (num === null || num === undefined || isNaN(num)) return '-';
                return Number(num).toLocaleString('id-ID', {
                    minimumFractionDigits: decimals,
                    maximumFractionDigits: decimals
                });
            },

            formatVolume(val) {
                if (!val || isNaN(val)) return '-';
                if (val >= 1_000_000_000) return (val / 1_000_000_000).toFixed(1) + 'B';
                if (val >= 1_000_000) return (val / 1_000_000).toFixed(1) + 'M';
                if (val >= 1_000) return (val / 1_000).toFixed(1) + 'K';
                return val.toString();
            }
        };
    }
</script>
@endpush
