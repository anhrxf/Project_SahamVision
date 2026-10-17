@extends('layouts.app')

@section('title', 'SahamVision Pro — Terminal Analisa Saham BEI')

@section('content')
<div class="space-y-2" x-data="dashboardTerminal()">

    <!-- Ringkasan Pasar: data dari config/market.php via View Composer -->
    <div class="bg-surface border border-theme rounded px-3 py-1.5 flex flex-wrap items-center justify-between text-xs font-mono tabular-nums">
        <div class="flex items-center gap-4 text-[11px]">
            <span>IHSG: <strong class="{{ $ihsg['pct'] >= 0 ? 'text-up' : 'text-down' }}">
                {{ number_format($ihsg['close'], 2, ',', '.') }}
                ({{ $ihsg['pct'] >= 0 ? '+' : '' }}{{ number_format($ihsg['pct'], 2, ',', '.') }}%)
            </strong></span>
            <span class="text-muted">|</span>
            <span class="text-muted">Turnover: <strong class="text-main">{{ $ihsg['turnover_display'] }}</strong></span>
            <span class="text-muted">|</span>
            <span class="text-muted">Volume: <strong class="text-main">{{ $ihsg['volume_display'] }}</strong></span>
            <span class="text-muted">|</span>
            <span class="text-muted">Asing: <strong class="{{ $ihsg['foreign_flow_value'] >= 0 ? 'text-up' : 'text-down' }}">{{ $ihsg['foreign_flow_display'] }}</strong></span>
        </div>

        <div class="flex items-center gap-3 text-[11px]">
            <span class="text-up font-semibold">&bull; {{ $ihsg['breadth_up'] }} Naik</span>
            <span class="text-down font-semibold">&bull; {{ $ihsg['breadth_down'] }} Turun</span>
            <span class="text-muted font-semibold">&bull; {{ $ihsg['breadth_unchanged'] }} Stagnan</span>
            <span class="text-muted">|</span>
            <span class="text-muted flex items-center gap-1 font-semibold">
                <span class="h-1.5 w-1.5 rounded-full bg-muted"></span>
                <span>{{ $totalActiveStocks }} Emiten Aktif</span>
            </span>
        </div>
    </div>

    <!-- Top Market Index Ticker Strip (TradingView Style) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
        @foreach($tickers as $ticker)
            <div 
                @click="selectStock('{{ $ticker->clean_symbol }}', {{ $ticker->current_price }}, '{{ addslashes($ticker->name) }}', '{{ $ticker->category }}', {{ $ticker->change_price }}, {{ $ticker->change_percent }}, '{{ $ticker->formatted_price }}', {{ $ticker->day_high }}, {{ $ticker->day_low }}, {{ $ticker->volume }}, '{{ $ticker->data_source ?? 'simulated' }}')"
                :class="selectedSymbol === '{{ $ticker->clean_symbol }}' ? 'border-brand ring-1 ring-brand' : 'border-theme'"
                class="bg-surface border p-2 rounded cursor-pointer hover:bg-panel transition-all"
            >
                <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold text-main font-mono">{{ $ticker->clean_symbol }}</span>
                    <span class="text-[10px] px-1 py-0.2 rounded font-mono uppercase bg-panel text-muted border border-theme">
                        {{ $ticker->category }}
                    </span>
                </div>
                <div class="text-sm font-semibold tabular-nums text-main mt-0.5"
                     x-text="getStock('{{ $ticker->clean_symbol }}')?.formatted_price || '{{ $ticker->formatted_price }}'">
                    {{ $ticker->formatted_price }}
                </div>
                <div class="flex items-center gap-1 text-[11px] tabular-nums font-medium mt-0.5"
                     :class="(getStock('{{ $ticker->clean_symbol }}')?.change_percent ?? {{ $ticker->change_percent }}) >= 0 ? 'text-up' : 'text-down'">
                    <span x-text="((getStock('{{ $ticker->clean_symbol }}')?.change_percent ?? {{ $ticker->change_percent }}) >= 0 ? '+' : '') + (getStock('{{ $ticker->clean_symbol }}')?.change_percent ?? {{ $ticker->change_percent }}) + '%'">
                        {{ $ticker->change_percent >= 0 ? '+' : '' }}{{ $ticker->change_percent }}%
                    </span>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Main Terminal Grid: Watchlist (3 cols), Center Big Chart (6 cols), Right Orderbook/Info (3 cols) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2">

        <!-- 1. LEFT PANEL: Full 72-Stock Watchlist with Live Search & Filter (3 cols) -->
        <div class="lg:col-span-3 bg-surface border border-theme rounded flex flex-col h-[740px]">
            <div class="p-2 border-b border-theme space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-1.5">
                        <span class="font-semibold text-main">Watchlist Emiten</span>
                        <span class="h-1.5 w-1.5 rounded-full bg-up animate-pulse" title="Realtime stream aktif"></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-[10px] text-muted font-mono" x-text="filteredWatchlist.length + ' Saham'"></span>
                        <button @click="sortBy('change_percent')" class="text-[9px] text-muted hover:text-main px-1" title="Urutkan berdasar perubahan">%</button>
                        <button @click="sortBy('symbol')" class="text-[9px] text-muted hover:text-main px-1" title="Urutkan berdasar kode">A-Z</button>
                    </div>
                </div>

                <!-- Instant Filter Input -->
                <div class="relative">
                    <input 
                        type="text" 
                        x-model="searchQuery" 
                        placeholder="Cari emiten atau sektor..." 
                        class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-xs text-main placeholder-muted focus:outline-none focus:border-brand font-mono"
                    >
                </div>
            </div>

            <!-- Category Pills -->
            <div class="flex items-center gap-1 px-2 py-1.5 border-b border-theme text-xs font-medium overflow-x-auto whitespace-nowrap">
                <button @click="categoryFilter = 'all'" :class="categoryFilter === 'all' ? 'bg-panel text-main font-semibold' : 'text-muted hover:text-main'" class="px-2 py-0.5 rounded text-[11px]">Semua</button>
                <button @click="categoryFilter = 'idx'" :class="categoryFilter === 'idx' ? 'bg-panel text-main font-semibold' : 'text-muted hover:text-main'" class="px-2 py-0.5 rounded text-[11px]">IDX</button>
            </div>

            <!-- Watchlist Rows Container -->
            <div class="flex-1 overflow-y-auto divide-y divide-theme">
                <template x-for="item in filteredWatchlist" :key="item.symbol">
                    <div 
                        @click="selectStock(item.symbol, item.price, item.name, item.category, item.change_price, item.change_percent, item.formatted_price, item.day_high, item.day_low, item.volume, item.data_source)"
                        :class="selectedSymbol === item.symbol ? 'bg-panel' : ''"
                        class="p-2 hover:bg-panel cursor-pointer transition-colors flex items-center justify-between text-xs"
                    >
                        <div>
                            <div class="flex items-center gap-1.5">
                                <span class="font-semibold text-main font-mono" x-text="item.symbol"></span>
                                <span class="text-[9px] px-1 rounded uppercase font-mono bg-main text-muted border border-theme" x-text="item.category"></span>
                                <span x-show="item.data_source === 'live' || item.data_source === 'verified'" class="h-1.5 w-1.5 rounded-full bg-up animate-pulse" title="Realtime live data"></span>
                            </div>
                            <div class="text-[11px] text-muted truncate max-w-[120px]" x-text="item.name"></div>
                        </div>

                        <div class="text-right tabular-nums">
                            <div class="font-semibold text-main" x-text="item.formatted_price"></div>
                            <div class="text-[11px] font-semibold" :class="item.change_percent >= 0 ? 'text-up' : 'text-down'">
                                <span x-text="(item.change_percent >= 0 ? '+' : '') + item.change_percent + '%'"></span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- 2. CENTER AREA: Big TradingView Lightweight Chart (6 cols) -->
        <div class="lg:col-span-6 bg-surface border border-theme rounded flex flex-col h-[740px]">
            
            <!-- Active Stock Header -->
            <div class="p-2.5 border-b border-theme flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-base font-bold font-mono text-main" x-text="selectedSymbol"></span>
                            <span class="text-[10px] text-muted font-normal truncate max-w-[180px]" x-text="selectedName"></span>
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-mono font-medium border"
                                  :class="selectedDataSource === 'live' || selectedDataSource === 'verified' ? 'text-up bg-up/10 border-up/30' : 'text-muted bg-panel border-theme'">
                                <span class="h-1.5 w-1.5 rounded-full"
                                      :class="selectedDataSource === 'live' || selectedDataSource === 'verified' ? 'bg-up animate-pulse' : 'bg-muted'"></span>
                                <span x-text="selectedDataSource === 'live' ? 'LIVE (15m delay)' : (selectedDataSource === 'verified' ? 'LIVE BEI' : 'SIMULASI')"></span>
                            </span>
                        </div>
                    </div>
                    <div class="flex items-baseline gap-2 tabular-nums">
                        <span class="text-base font-bold text-main" x-text="selectedFormattedPrice"></span>
                        <span class="text-xs font-semibold" :class="selectedChangePct >= 0 ? 'text-up' : 'text-down'" x-text="(selectedChangePct >= 0 ? '+' : '') + selectedChangePrice + ' (' + (selectedChangePct >= 0 ? '+' : '') + selectedChangePct + '%)'"></span>
                    </div>
                </div>

                <div class="flex items-center gap-2 text-xs font-mono">
                    <a :href="'/stocks/' + selectedSymbol" class="px-2.5 py-1 rounded bg-brand text-white font-semibold hover:bg-brand-hover transition-colors text-[11px]">
                        Halaman Detail &rarr;
                    </a>
                </div>
            </div>

            <!-- Toolbar: Timeframes, Chart Types & Indicators -->
            <div class="px-2.5 py-1 border-b border-theme flex flex-wrap items-center justify-between text-xs bg-panel">
                <!-- Timeframe Pills -->
                <div class="flex items-center gap-1 font-mono text-[11px]">
                    <template x-for="tf in ['1m', '5m', '15m', '1j', '1H', '1M', '1B', '1T']" :key="tf">
                        <button 
                            @click="timeframe = tf; renderChart()" 
                            :class="timeframe === tf ? 'text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'"
                            class="px-1.5 py-0.5 transition-colors"
                            x-text="tf"
                        ></button>
                    </template>
                </div>

                <!-- Chart Type & Indicators Toggle -->
                <div class="flex items-center gap-3 text-xs">
                    <div class="flex items-center gap-1 font-mono text-[11px]">
                        <button @click="chartType = 'candlestick'; renderChart()" :class="chartType === 'candlestick' ? 'text-brand font-semibold' : 'text-muted hover:text-main'">Candle</button>
                        <span class="text-muted">|</span>
                        <button @click="chartType = 'line'; renderChart()" :class="chartType === 'line' ? 'text-brand font-semibold' : 'text-muted hover:text-main'">Line</button>
                        <span class="text-muted">|</span>
                        <button @click="chartType = 'area'; renderChart()" :class="chartType === 'area' ? 'text-brand font-semibold' : 'text-muted hover:text-main'">Area</button>
                    </div>

                    <span class="text-muted">|</span>

                    <div class="flex items-center gap-2 text-[11px]">
                        <label class="flex items-center gap-1 cursor-pointer text-muted hover:text-main">
                            <input type="checkbox" x-model="showEMA" @change="renderChart()" class="rounded border-theme text-brand">
                            <span>EMA 20/50</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Crosshair OHLC Legend Strip -->
            <div class="px-3 py-1 bg-surface border-b border-theme text-[11px] font-mono flex items-center gap-4 text-muted tabular-nums">
                <span>O: <strong class="text-main" x-text="ohlc.open"></strong></span>
                <span>H: <strong class="text-main" x-text="ohlc.high"></strong></span>
                <span>L: <strong class="text-main" x-text="ohlc.low"></strong></span>
                <span>C: <strong class="text-main" x-text="ohlc.close"></strong></span>
                <span>Vol: <strong class="text-main" x-text="ohlc.volume"></strong></span>
            </div>

            <!-- Chart Canvas Container -->
            <div class="flex-1 w-full h-full relative p-2" id="lightweightChartContainer"></div>
        </div>

        <!-- 3. RIGHT PANEL: 10-Level Orderbook, Fundamental, & Running Trade (3 cols) -->
        <div class="lg:col-span-3 bg-surface border border-theme rounded flex flex-col h-[740px]">
            
            <div class="p-2 border-b border-theme flex items-center justify-around text-xs font-medium">
                <button @click="rightTab = 'orderbook'" :class="rightTab === 'orderbook' ? 'text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'" class="pb-1 transition-colors">
                    Order Book
                </button>
                <button @click="rightTab = 'analisa'; if (!analysisData || analysisSymbol !== selectedSymbol) fetchAnalysis(selectedSymbol)" :class="rightTab === 'analisa' ? 'text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'" class="pb-1 transition-colors flex items-center gap-1">
                    <span>Analisa AI</span>
                    <span class="text-[9px] px-1 py-0.2 rounded bg-brand/20 text-brand font-mono font-bold">PRO</span>
                </button>
                <button @click="rightTab = 'fundamental'" :class="rightTab === 'fundamental' ? 'text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'" class="pb-1 transition-colors">
                    Fundamental
                </button>
                <button @click="rightTab = 'trades'" :class="rightTab === 'trades' ? 'text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main'" class="pb-1 transition-colors flex items-center gap-1">
                    <span>Trades</span>
                    <span class="h-1.5 w-1.5 rounded-full bg-up animate-pulse"></span>
                </button>
            </div>

            <!-- Orderbook Tab -->
            <div x-show="rightTab === 'orderbook'" class="flex-1 overflow-y-auto p-2 space-y-2">
                <div class="flex items-center justify-between text-[11px] font-mono border-b border-theme pb-1">
                    <span class="text-up font-semibold">Bid: <span x-text="orderbook.totalBid"></span></span>
                    <span class="text-[10px] text-muted" x-text="orderbook.status"></span>
                    <span class="text-down font-semibold">Offer: <span x-text="orderbook.totalOffer"></span></span>
                </div>

                <div class="w-full h-1 bg-down/30 rounded-full overflow-hidden flex">
                    <div class="bg-up h-full" :style="'width: ' + orderbook.bidPct + '%'"></div>
                </div>

                <table class="w-full text-xs font-mono">
                    <thead class="text-[10px] text-muted uppercase border-b border-theme">
                        <tr>
                            <th class="py-1 text-left text-up">Lot</th>
                            <th class="py-1 text-right text-up">Bid</th>
                            <th class="py-1 text-left text-down">Offer</th>
                            <th class="py-1 text-right text-down">Lot</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-theme/40 tabular-nums">
                        <template x-for="(row, idx) in orderbook.rows" :key="idx">
                            <tr class="hover:bg-panel transition-colors">
                                <td class="py-0.5 relative text-left">
                                    <div class="absolute inset-y-0 right-0 bg-up/10 pointer-events-none" :style="'width: ' + row.bidPercent + '%'"></div>
                                    <span class="relative z-10 text-[11px] text-muted" x-text="row.bidLot"></span>
                                </td>
                                <td class="py-0.5 text-right font-semibold text-up" x-text="row.bidPrice"></td>
                                <td class="py-0.5 font-semibold text-down" x-text="row.offerPrice"></td>
                                <td class="py-0.5 relative text-right">
                                    <div class="absolute inset-y-0 left-0 bg-down/10 pointer-events-none" :style="'width: ' + row.offerPercent + '%'"></div>
                                    <span class="relative z-10 text-[11px] text-muted" x-text="row.offerLot"></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>

                <div class="pt-2 border-t border-theme">
                    <a href="{{ route('paper-trading.index') }}" class="w-full block text-center py-1.5 rounded bg-brand hover:bg-brand-hover text-white text-xs font-semibold transition-colors">
                        Simulasi Order Beli / Jual
                    </a>
                </div>
            </div>

            <!-- Analisa AI Tab -->
            <div x-show="rightTab === 'analisa'" class="flex-1 overflow-y-auto p-3 space-y-3 text-xs" x-cloak>
                <div x-show="analysisLoading" class="py-12 text-center text-muted space-y-2">
                    <svg class="animate-spin h-6 w-6 text-brand mx-auto" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <div class="text-[11px]">Menganalisis sinyal konfluensi <span x-text="selectedSymbol"></span>...</div>
                </div>

                <div x-show="!analysisLoading && analysisData" class="space-y-3">
                    <!-- Signal Banner -->
                    <div class="p-2.5 rounded border border-theme bg-panel space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase"
                                  :class="analysisData && analysisData.signal_type && analysisData.signal_type.includes('BUY') ? 'text-up bg-up/10 border border-up/30' : (analysisData && analysisData.signal_type && analysisData.signal_type.includes('SELL') ? 'text-down bg-down/10 border border-down/30' : 'text-muted bg-panel border-theme')"
                                  x-text="analysisData?.signal_type || 'NETRAL'"></span>
                            <div class="text-[11px] font-mono">
                                <span class="text-muted">Akurasi: </span>
                                <strong class="text-main" x-text="(analysisData?.confidence_score || 0) + '%'"></strong>
                            </div>
                        </div>
                        <p class="text-[11px] text-muted leading-relaxed" x-text="analysisData?.notes || ''"></p>
                    </div>

                    <!-- Target Levels -->
                    <div class="grid grid-cols-2 gap-1.5 font-mono text-[11px] tabular-nums">
                        <div class="bg-panel p-2 rounded border border-theme">
                            <span class="text-[9px] text-muted uppercase block">Entry</span>
                            <span class="font-bold text-main" x-text="'Rp ' + Number(analysisData?.entry_price || 0).toLocaleString('id-ID')"></span>
                        </div>
                        <div class="bg-panel p-2 rounded border border-theme">
                            <span class="text-[9px] text-down uppercase block">Stop Loss</span>
                            <span class="font-bold text-down" x-text="'Rp ' + Number(analysisData?.stop_loss || 0).toLocaleString('id-ID')"></span>
                        </div>
                        <div class="bg-panel p-2 rounded border border-theme">
                            <span class="text-[9px] text-up uppercase block">Target TP1</span>
                            <span class="font-bold text-up" x-text="'Rp ' + Number(analysisData?.take_profit_1 || 0).toLocaleString('id-ID')"></span>
                        </div>
                        <div class="bg-panel p-2 rounded border border-theme">
                            <span class="text-[9px] text-muted uppercase block">Risk:Reward</span>
                            <span class="font-bold text-main" x-text="'1 : ' + (analysisData?.risk_reward_ratio || 0)"></span>
                        </div>
                    </div>

                    <!-- Confluence Factors -->
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-semibold text-muted uppercase">Faktor Konfluensi</div>
                        <template x-for="(factor, fIdx) in (analysisData?.confluence_factors || [])" :key="fIdx">
                            <div class="p-2 rounded bg-panel border border-theme/70 space-y-0.5">
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="font-semibold text-main" x-text="factor.name"></span>
                                    <span class="text-[9px] font-mono px-1 py-0.2 rounded"
                                          :class="factor.impact && factor.impact.includes('BULLISH') ? 'text-up bg-up/10' : (factor.impact && factor.impact.includes('BEARISH') ? 'text-down bg-down/10' : 'text-muted bg-main')"
                                          x-text="factor.badge || factor.impact"></span>
                                </div>
                                <div class="text-[10px] text-muted leading-tight" x-text="factor.detail"></div>
                            </div>
                        </template>
                    </div>

                    <!-- Deep Analysis Link -->
                    <div class="pt-2 border-t border-theme">
                        <a :href="'/stocks/' + selectedSymbol + '?tab=analisa'" class="w-full block text-center py-1.5 rounded bg-brand/10 hover:bg-brand/20 text-brand border border-brand/30 text-xs font-semibold transition-colors">
                            Buka Analisa Lengkap &amp; Matriks Teknikal &rarr;
                        </a>
                    </div>
                </div>

                <div x-show="!analysisLoading && !analysisData" class="py-12 text-center text-muted text-xs">
                    Pilih saham untuk melihat analisa AI.
                </div>
            </div>

            <!-- Fundamental Tab -->
            <div x-show="rightTab === 'fundamental'" class="flex-1 overflow-y-auto p-3 space-y-3 text-xs" x-cloak>
                <div class="font-semibold text-main text-xs border-b border-theme pb-1">
                    Statistik &amp; Rasio Utama
                </div>
                <div class="space-y-1.5 tabular-nums">
                    <div class="flex items-center justify-between py-1 border-b border-theme/50">
                        <span class="text-muted">Harga Terakhir</span>
                        <span class="font-semibold text-main" x-text="selectedFormattedPrice"></span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-theme/50">
                        <span class="text-muted">Perubahan</span>
                        <span class="font-semibold tabular-nums" :class="selectedChangePct >= 0 ? 'text-up' : 'text-down'"
                              x-text="(selectedChangePct >= 0 ? '+' : '') + selectedChangePrice + ' (' + (selectedChangePct >= 0 ? '+' : '') + selectedChangePct + '%)'"></span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-theme/50">
                        <span class="text-muted">Volume Penutupan</span>
                        <span class="font-semibold text-main text-[10px] text-muted italic">Simulasi</span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-theme/50">
                        <span class="text-muted">P/E Ratio</span>
                        <span class="font-semibold text-muted italic text-[10px]">Simulasi</span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-theme/50">
                        <span class="text-muted">PBV Ratio</span>
                        <span class="font-semibold text-muted italic text-[10px]">Simulasi</span>
                    </div>
                    <div class="flex items-center justify-between py-1">
                        <span class="text-muted">Sumber Data</span>
                        <span class="text-[9px] px-1.5 py-0.5 rounded border"
                              :class="selectedDataSource === 'live' || selectedDataSource === 'verified' ? 'bg-up/10 text-up border-up/30 font-semibold' : 'bg-muted/20 text-muted border-theme'"
                              x-text="selectedDataSource === 'live' ? 'LIVE (15m delay)' : (selectedDataSource === 'verified' ? 'LIVE BEI' : 'Simulasi')"></span>
                    </div>
                </div>

                <div class="mt-4 p-2.5 rounded bg-panel border border-theme space-y-1.5 font-mono text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-muted text-[11px]">Sinyal Teknikal</span>
                        <span class="text-[9px] px-1.5 py-0.5 rounded bg-muted/20 text-muted border border-theme">Simulasi</span>
                    </div>
                    <div class="text-[10px] text-muted italic leading-relaxed">
                        Data teknikal bersifat simulasi. Bukan rekomendasi investasi. Lakukan riset mandiri sebelum mengambil keputusan.
                    </div>
                </div>
            </div>

            <!-- Running Trade Tab -->
            <div x-show="rightTab === 'trades'" class="flex-1 overflow-y-auto divide-y divide-theme/50 text-[11px] font-mono" x-cloak>
                <template x-for="(trade, index) in runningTrades" :key="index">
                    <div class="grid grid-cols-4 px-2 py-1.5 hover:bg-panel transition-colors tabular-nums items-center">
                        <span class="text-muted text-[10px]" x-text="trade.time"></span>
                        <span class="font-semibold text-main" x-text="trade.symbol"></span>
                        <span class="text-right font-medium" :class="trade.action === 'BUY' ? 'text-up' : 'text-down'" x-text="trade.price"></span>
                        <span class="text-right text-muted" x-text="trade.lot + ' lot'"></span>
                    </div>
                </template>
            </div>

        </div>

    </div>

</div>
@endsection

@push('scripts')
<script>
    function dashboardTerminal() {
        // 20 saham default watchlist
        const DEFAULT_WATCHLIST = [
            'BBCA','BBRI','BMRI','BBNI','ASII','TLKM','GOTO','BRIS',
            'EXCL','TOWR','KLBF','UNVR','INDF','GGRM','SIDO',
            'PGAS','HRTA','ESSA','ISAT','MAPI'
        ];

        return {
            categoryFilter: 'all',
            searchQuery: '',
            selectedSymbol: '{{ $tickers->first()?->clean_symbol ?? "BBCA" }}',
            selectedName: '{{ addslashes($tickers->first()?->name ?? "Bank Central Asia Tbk") }}',
            selectedPrice: {{ $tickers->first()?->current_price ?? 5400 }},
            selectedChangePrice: {{ $tickers->first()?->change_price ?? 0 }},
            selectedChangePct: {{ $tickers->first()?->change_percent ?? 0 }},
            selectedFormattedPrice: '{{ $tickers->first()?->formatted_price ?? "Rp 0" }}',
            selectedDataSource: '{{ $tickers->first()?->data_source ?? "simulated" }}',
            timeframe: '1H',
            chartType: 'candlestick',
            showEMA: false,
            rightTab: 'orderbook',
            analysisData: null,
            analysisSymbol: null,
            analysisLoading: false,
            sortCol: 'symbol',
            sortDir: 1,
            allStocks: @json($allWatchlist).map(s => ({
                symbol: s.clean_symbol,
                full_symbol: s.symbol,
                name: s.name,
                category: s.category,
                sector: s.sector,
                price: parseFloat(s.current_price) || 0,
                change_price: parseFloat(s.change_price) || 0,
                change_percent: parseFloat(s.change_percent) || 0,
                formatted_price: s.formatted_price,
                day_high: parseFloat(s.day_high) || 0,
                day_low: parseFloat(s.day_low) || 0,
                volume: parseInt(s.volume) || 0,
                data_source: s.data_source || 'simulated'
            })),
            runningTrades: @json($runningTrades),
            ohlc: { open: '-', high: '-', low: '-', close: '-', volume: '-' },
            orderbook: { totalBid: '-', totalOffer: '-', bidPct: 50, rows: [], status: '' },

            // Helper untuk cari stock di list
            getStock(symbol) {
                return this.allStocks.find(s => s.symbol === symbol || s.full_symbol === symbol);
            },

            // Watchlist dari localStorage, fallback ke default
            get watchlistSymbols() {
                try {
                    const saved = JSON.parse(localStorage.getItem('sv_watchlist') || 'null');
                    return Array.isArray(saved) && saved.length > 0 ? saved : DEFAULT_WATCHLIST;
                } catch { return DEFAULT_WATCHLIST; }
            },

            get filteredWatchlist() {
                const wl = this.watchlistSymbols;
                const q  = this.searchQuery.toLowerCase().trim();
                let list = this.allStocks.filter(s => {
                    const inWl = this.categoryFilter === 'all'
                        ? wl.includes(s.symbol)
                        : (s.category === this.categoryFilter);
                    const matchQ = !q || s.symbol.toLowerCase().includes(q) || s.name.toLowerCase().includes(q);
                    return inWl && matchQ;
                });
                // Sort
                list = list.slice().sort((a, b) => {
                    let va = a[this.sortCol], vb = b[this.sortCol];
                    if (typeof va === 'string') return this.sortDir * va.localeCompare(vb);
                    return this.sortDir * (va - vb);
                });
                return list;
            },

            sortBy(col) {
                if (this.sortCol === col) this.sortDir *= -1;
                else { this.sortCol = col; this.sortDir = 1; }
            },

            init() {
                this.$nextTick(() => { this.initChart(); });
                this.loadOrderbook();
                this.fetchLiveQuote(this.selectedSymbol);
                this.refreshWatchlistPrices();

                // Polling live intervals
                this._quoteInterval = setInterval(() => {
                    this.fetchLiveQuote(this.selectedSymbol);
                    this.loadOrderbook();
                }, 10000);

                this._tradesInterval = setInterval(() => {
                    this.loadRunningTrades();
                }, 4000);

                this._wlInterval = setInterval(() => {
                    this.refreshWatchlistPrices();
                }, 25000);

                // Update tema chart saat tema berubah
                window.addEventListener('theme-changed', (e) => {
                    if (window._svChart) {
                        const isDark = e.detail.isDark;
                        window._svChart.applyOptions({
                            layout: {
                                background: { color: isDark ? '#1E222D' : '#F8F9FD' },
                                textColor: '#787B86'
                            },
                            grid: {
                                vertLines: { color: isDark ? '#2A2E39' : '#E0E3EB' },
                                horzLines: { color: isDark ? '#2A2E39' : '#E0E3EB' }
                            }
                        });
                    }
                });
            },

            selectStock(symbol, price, name, category, chgPrice, chgPct, formattedPrice, high, low, vol, dataSource = null) {
                this.selectedSymbol = symbol;
                this.selectedName   = name;
                this.selectedPrice  = price;
                this.selectedChangePrice = chgPrice;
                this.selectedChangePct   = chgPct;
                this.selectedFormattedPrice = formattedPrice;
                this.selectedDataSource = dataSource || this.getStock(symbol)?.data_source || 'simulated';
                this.loadOrderbook();
                this.renderChart();
                this.fetchLiveQuote(symbol);
                if (this.rightTab === 'analisa') {
                    this.fetchAnalysis(symbol);
                }
            },

            async fetchAnalysis(symbol) {
                if (!symbol) return;
                this.analysisLoading = true;
                this.analysisSymbol = symbol;
                try {
                    const res = await fetch(`/api/v1/stocks/${encodeURIComponent(symbol)}`);
                    if (!res.ok) throw new Error('API error');
                    const json = await res.json();
                    if (json.status === 'success' && json.data) {
                        this.analysisData = json.data.confluence_analysis || json.data.analysis || null;
                    }
                } catch(e) {
                    console.error('Failed to load analysis:', e);
                } finally {
                    this.analysisLoading = false;
                }
            },

            async fetchLiveQuote(symbol) {
                try {
                    const res = await fetch(`/api/v1/quote/${symbol}`);
                    const json = await res.json();
                    if (json.status === 'success' && json.data) {
                        const d = json.data;
                        if (this.selectedSymbol === symbol) {
                            this.selectedPrice = d.price;
                            this.selectedChangePrice = d.change;
                            this.selectedChangePct = d.change_percent;
                            this.selectedFormattedPrice = d.formatted_price;
                            this.selectedDataSource = d.data_source || 'live';
                        }
                        const idx = this.allStocks.findIndex(s => s.symbol === symbol || s.full_symbol === symbol);
                        if (idx !== -1) {
                            this.allStocks[idx].price = d.price;
                            this.allStocks[idx].change_price = d.change;
                            this.allStocks[idx].change_percent = d.change_percent;
                            this.allStocks[idx].formatted_price = d.formatted_price;
                            this.allStocks[idx].data_source = d.data_source || 'live';
                            if (d.day_high) this.allStocks[idx].day_high = d.day_high;
                            if (d.day_low) this.allStocks[idx].day_low = d.day_low;
                            if (d.volume) this.allStocks[idx].volume = d.volume;
                        }
                    }
                } catch(e) {}
            },

            async refreshWatchlistPrices() {
                try {
                    const syms = this.watchlistSymbols.slice(0, 20).join(',');
                    const res = await fetch(`/api/v1/quotes?symbols=${syms}&live=1`);
                    const json = await res.json();
                    if (json.status === 'success' && Array.isArray(json.data)) {
                        json.data.forEach(q => {
                            const sym = q.clean_symbol || q.symbol;
                            const idx = this.allStocks.findIndex(s => s.symbol === sym || s.full_symbol === q.symbol);
                            if (idx !== -1) {
                                this.allStocks[idx].price = q.price;
                                this.allStocks[idx].change_price = q.change;
                                this.allStocks[idx].change_percent = q.change_percent;
                                this.allStocks[idx].formatted_price = q.formatted_price;
                                this.allStocks[idx].data_source = q.data_source || 'live';
                            }
                            if (this.selectedSymbol === sym) {
                                this.selectedPrice = q.price;
                                this.selectedChangePrice = q.change;
                                this.selectedChangePct = q.change_percent;
                                this.selectedFormattedPrice = q.formatted_price;
                                this.selectedDataSource = q.data_source || 'live';
                            }
                        });
                    }
                } catch(e) {}
            },

            async loadRunningTrades() {
                try {
                    const res = await fetch('/api/v1/running-trades');
                    const json = await res.json();
                    if (json.status === 'success' && Array.isArray(json.data)) {
                        this.runningTrades = json.data;
                    }
                } catch(e) {}
            },

            async loadOrderbook() {
                try {
                    const res = await fetch(`/api/v1/orderbook/${this.selectedSymbol}`);
                    const json = await res.json();
                    if (json.status !== 'success') return;
                    const d = json.data;
                    const rows = d.bids.map((bid, i) => ({
                        bidLot:     bid.lot.toLocaleString('id-ID'),
                        bidPrice:   bid.price.toLocaleString('id-ID'),
                        bidPercent: bid.percent,
                        offerPrice: d.offers[i].price.toLocaleString('id-ID'),
                        offerLot:   d.offers[i].lot.toLocaleString('id-ID'),
                        offerPercent: d.offers[i].percent
                    }));
                    this.orderbook = {
                        totalBid:   d.total_bid_lot.toLocaleString('id-ID') + ' lot',
                        totalOffer: d.total_offer_lot.toLocaleString('id-ID') + ' lot',
                        bidPct:     d.bid_pressure_percent,
                        status:     d.status,
                        rows
                    };
                } catch(e) {
                    console.error('Gagal memuat order book:', e);
                }
            },

            initChart() {
                const container = document.getElementById('lightweightChartContainer');
                if (!container || typeof LightweightCharts === 'undefined') return;

                container.innerHTML = '';
                const isDark = document.documentElement.classList.contains('dark');

                // Simpan instance di luar Alpine agar tidak bereaksi
                window._svChart = LightweightCharts.createChart(container, {
                    width: container.clientWidth,
                    height: container.clientHeight || 580,
                    layout: {
                        background: { color: isDark ? '#1E222D' : '#F8F9FD' },
                        textColor: '#787B86',
                        fontSize: 11,
                        fontFamily: 'Inter, sans-serif'
                    },
                    grid: {
                        vertLines: { color: isDark ? 'rgba(42,46,57,0.4)' : 'rgba(224,227,235,0.6)' },
                        horzLines: { color: isDark ? 'rgba(42,46,57,0.4)' : 'rgba(224,227,235,0.6)' }
                    },
                    crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
                    rightPriceScale: { borderColor: isDark ? '#2A2E39' : '#E0E3EB' },
                    timeScale: { borderColor: isDark ? '#2A2E39' : '#E0E3EB', timeVisible: true }
                });

                // ResizeObserver untuk lebar responsif
                this._resizeObs = new ResizeObserver(() => {
                    if (window._svChart && container) {
                        window._svChart.applyOptions({ width: container.clientWidth });
                    }
                });
                this._resizeObs.observe(container);

                // Daftar crosshair SEKALI — pakai closure
                const self = this;
                window._svChart.subscribeCrosshairMove(param => {
                    const cs = window._svCandleSeries;
                    const vs = window._svVolumeSeries;
                    if (param.time && param.seriesData && cs) {
                        const bar = param.seriesData.get(cs);
                        if (bar) {
                            self.ohlc = {
                                open: (bar.open ?? bar.value ?? 0).toLocaleString('id-ID'),
                                high: (bar.high ?? bar.value ?? 0).toLocaleString('id-ID'),
                                low:  (bar.low  ?? bar.value ?? 0).toLocaleString('id-ID'),
                                close:(bar.close ?? bar.value ?? 0).toLocaleString('id-ID'),
                                volume: vs && param.seriesData.get(vs)
                                    ? (Math.round(param.seriesData.get(vs).value / 1_000_000 * 10) / 10) + 'M'
                                    : self.ohlc.volume
                            };
                        }
                    }
                });

                this.renderChart();
            },

            async renderChart() {
                const chart = window._svChart;
                if (!chart) return;

                // Hapus series lama
                if (window._svCandleSeries) { try { chart.removeSeries(window._svCandleSeries); } catch(e){} window._svCandleSeries = null; }
                if (window._svVolumeSeries) { try { chart.removeSeries(window._svVolumeSeries); } catch(e){} window._svVolumeSeries = null; }
                if (window._svEmaSeries)    { try { chart.removeSeries(window._svEmaSeries); }    catch(e){} window._svEmaSeries    = null; }

                // Ambil data candle dari API
                let candles = [];
                try {
                    const sym = this.selectedSymbol || 'BBCA';
                    const res = await fetch(`/api/v1/candles/${sym}?tf=${this.timeframe}`);
                    const json = await res.json();
                    candles = json.data || [];
                } catch(e) {
                    console.error('Gagal memuat candle:', e);
                    return;
                }

                if (candles.length === 0) return;

                // Deduplikasi dan urutkan ascending secara ketat berdasarkan time
                const seen = new Set();
                const sorted = [];
                for (const c of candles) {
                    if (!c || c.time === undefined || c.time === null) continue;
                    if (!seen.has(c.time)) {
                        seen.add(c.time);
                        sorted.push({
                            time: c.time,
                            open: Number(c.open || 0),
                            high: Number(c.high || 0),
                            low: Number(c.low || 0),
                            close: Number(c.close || 0),
                            volume: Number(c.volume || 0)
                        });
                    }
                }

                sorted.sort((a, b) => {
                    if (typeof a.time === 'number' && typeof b.time === 'number') {
                        return a.time - b.time;
                    }
                    return String(a.time).localeCompare(String(b.time));
                });

                candles = sorted;
                if (candles.length === 0) return;

                // Volume series
                const volData = candles.map(c => ({
                    time: c.time,
                    value: c.volume,
                    color: c.close >= c.open ? 'rgba(8,153,129,0.25)' : 'rgba(242,54,69,0.25)'
                }));

                window._svVolumeSeries = chart.addHistogramSeries({
                    priceFormat: { type: 'volume' },
                    priceScaleId: '',
                });
                window._svVolumeSeries.priceScale().applyOptions({ scaleMargins: { top: 0.82, bottom: 0 } });
                window._svVolumeSeries.setData(volData);

                // Candle/line/area series
                if (this.chartType === 'candlestick') {
                    window._svCandleSeries = chart.addCandlestickSeries({
                        upColor: '#089981', downColor: '#F23645',
                        borderUpColor: '#089981', borderDownColor: '#F23645',
                        wickUpColor: '#089981', wickDownColor: '#F23645',
                    });
                    window._svCandleSeries.setData(candles);
                } else if (this.chartType === 'line') {
                    window._svCandleSeries = chart.addLineSeries({ color: '#2962FF', lineWidth: 2 });
                    window._svCandleSeries.setData(candles.map(c => ({ time: c.time, value: c.close })));
                } else {
                    window._svCandleSeries = chart.addAreaSeries({
                        topColor: 'rgba(41,98,255,0.25)', bottomColor: 'rgba(41,98,255,0.02)',
                        lineColor: '#2962FF', lineWidth: 2
                    });
                    window._svCandleSeries.setData(candles.map(c => ({ time: c.time, value: c.close })));
                }

                // EMA 20
                if (this.showEMA && candles.length >= 20) {
                    const k = 2 / (20 + 1);
                    let ema = candles.slice(0, 20).reduce((s, c) => s + c.close, 0) / 20;
                    const emaData = candles.map((c, i) => {
                        if (i < 20) { ema = candles.slice(0, i + 1).reduce((s, x) => s + x.close, 0) / (i + 1); }
                        else        { ema = c.close * k + ema * (1 - k); }
                        return { time: c.time, value: parseFloat(ema.toFixed(2)) };
                    });
                    window._svEmaSeries = chart.addLineSeries({
                        color: '#F5A623', lineWidth: 1,
                        lineStyle: LightweightCharts.LineStyle.Dashed
                    });
                    window._svEmaSeries.setData(emaData);
                }

                chart.timeScale().fitContent();

                // Update OHLC dari candle terakhir
                const last = candles[candles.length - 1];
                this.ohlc = {
                    open:   last.open.toLocaleString('id-ID'),
                    high:   last.high.toLocaleString('id-ID'),
                    low:    last.low.toLocaleString('id-ID'),
                    close:  last.close.toLocaleString('id-ID'),
                    volume: (Math.round(last.volume / 1_000_000 * 10) / 10) + 'M'
                };
            }
        }
    }
</script>
@endpush
