@extends('layouts.app')

@section('title', 'Portofolio & Analisa Aset — SahamVision Pro')

@section('content')
<div class="space-y-4" x-data="{ openNewOrderModal: false, activeTab: 'holdings' }">

    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-surface border border-theme rounded-lg p-3.5">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-lg font-bold text-main tracking-tight">Portofolio &amp; Kinerja Investasi</h1>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-brand/10 text-brand border border-brand/20">
                    <span class="w-1.5 h-1.5 rounded-full bg-brand animate-ping"></span>
                    Mark-to-Market Realtime
                </span>
            </div>
            <p class="text-xs text-muted mt-1">Evaluasi performa portofolio saham IDX dengan valuasi harga riil (Yahoo Finance &amp; GoAPI).</p>
        </div>

        <div class="flex items-center gap-2">
            <form action="{{ route('paper-trading.reset') }}" method="POST" onsubmit="return confirm('Reset modal dan seluruh posisi portofolio ke Rp 100.000.000?');">
                @csrf
                <button type="submit" class="btn btn-secondary text-xs btn-lift">
                    <svg class="w-3.5 h-3.5 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>Reset Modal</span>
                </button>
            </form>

            <button 
                @click="openNewOrderModal = true"
                class="btn btn-primary text-xs btn-lift"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Beli / Jual Saham</span>
            </button>
        </div>
    </div>

    <!-- Executive Metric Cards (Tabular Nums) -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 font-mono tabular-nums">
        <!-- Total Nilai Ekuitas -->
        <div class="bg-surface border border-theme rounded-lg p-3 relative overflow-hidden group">
            <div class="flex items-center justify-between text-[11px] text-muted">
                <span>TOTAL EKUITAS</span>
                <span class="text-[10px] font-sans px-1.5 py-0.2 rounded bg-panel border border-theme">NAV</span>
            </div>
            <div class="text-xl font-bold text-main mt-1 tracking-tight">
                Rp {{ number_format($portfolio['total_equity'], 0, ',', '.') }}
            </div>
            <div class="flex items-center gap-1.5 mt-1 text-xs font-semibold {{ $portfolio['total_return_pct'] >= 0 ? 'text-up' : 'text-down' }}">
                <span>{{ $portfolio['total_return_pct'] >= 0 ? '▲ +' : '▼ ' }}{{ $portfolio['total_return_pct'] }}%</span>
                <span class="text-[10px] text-muted font-normal font-sans">dari modal Rp {{ number_format($portfolio['initial_capital'] / 1000000, 0) }}jt</span>
            </div>
        </div>

        <!-- Floating PnL (Unrealized) -->
        <div class="bg-surface border border-theme rounded-lg p-3 relative overflow-hidden group">
            <div class="flex items-center justify-between text-[11px] text-muted">
                <span>FLOATING P&amp;L</span>
                <span class="text-[10px] font-sans px-1.5 py-0.2 rounded {{ $portfolio['unrealized_pnl'] >= 0 ? 'bg-up/10 text-up' : 'bg-down/10 text-down' }}">
                    {{ $portfolio['open_positions_count'] }} Posisi
                </span>
            </div>
            <div class="text-xl font-bold {{ $portfolio['unrealized_pnl'] >= 0 ? 'text-up' : 'text-down' }} mt-1 tracking-tight">
                {{ $portfolio['unrealized_pnl'] >= 0 ? '+' : '' }}Rp {{ number_format($portfolio['unrealized_pnl'], 0, ',', '.') }}
            </div>
            <div class="text-xs font-semibold mt-1 {{ $portfolio['unrealized_pnl'] >= 0 ? 'text-up' : 'text-down' }}">
                {{ $portfolio['unrealized_pnl_pct'] >= 0 ? '+' : '' }}{{ $portfolio['unrealized_pnl_pct'] }}% (Belum Terealisasi)
            </div>
        </div>

        <!-- Realized PnL -->
        <div class="bg-surface border border-theme rounded-lg p-3 relative overflow-hidden group">
            <div class="flex items-center justify-between text-[11px] text-muted">
                <span>REALIZED P&amp;L</span>
                <span class="text-[10px] font-sans px-1.5 py-0.2 rounded bg-panel border border-theme">Closed Trades</span>
            </div>
            <div class="text-xl font-bold {{ $portfolio['realized_pnl'] >= 0 ? 'text-up' : 'text-down' }} mt-1 tracking-tight">
                {{ $portfolio['realized_pnl'] >= 0 ? '+' : '' }}Rp {{ number_format($portfolio['realized_pnl'], 0, ',', '.') }}
            </div>
            <div class="text-[11px] text-muted mt-1 font-sans">
                {{ $portfolio['win_count'] }} Menang &bull; {{ $portfolio['loss_count'] }} Kalah
            </div>
        </div>

        <!-- Kas Tunai vs Investasi Aktif -->
        <div class="bg-surface border border-theme rounded-lg p-3 relative overflow-hidden group">
            <div class="flex items-center justify-between text-[11px] text-muted">
                <span>KAS TUNAI &bull; BOBOT</span>
                <span class="text-[10px] font-semibold text-main">{{ $portfolio['cash_weight_pct'] }}% Kas</span>
            </div>
            <div class="text-xl font-bold text-main mt-1 tracking-tight">
                Rp {{ number_format($portfolio['cash_balance'], 0, ',', '.') }}
            </div>
            <!-- Progress Bar Alokasi Kas vs Saham -->
            <div class="w-full bg-panel h-2 rounded-full mt-2 overflow-hidden flex">
                <div class="bg-brand h-full" style="width: {{ $portfolio['equity_weight_pct'] }}%" title="Saham: {{ $portfolio['equity_weight_pct'] }}%"></div>
                <div class="bg-emerald-500 h-full" style="width: {{ $portfolio['cash_weight_pct'] }}%" title="Kas: {{ $portfolio['cash_weight_pct'] }}%"></div>
            </div>
        </div>
    </div>

    <!-- Secondary Trading Stats Row -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs font-mono tabular-nums">
        <div class="bg-surface/80 border border-theme rounded p-2.5 flex items-center justify-between">
            <span class="text-muted text-[11px]">Win Rate</span>
            <span class="font-bold {{ $portfolio['win_rate'] >= 50 ? 'text-up' : 'text-down' }}">{{ $portfolio['win_rate'] }}%</span>
        </div>
        <div class="bg-surface/80 border border-theme rounded p-2.5 flex items-center justify-between">
            <span class="text-muted text-[11px]">Profit Factor</span>
            <span class="font-bold text-main">{{ $portfolio['profit_factor'] }}x</span>
        </div>
        <div class="bg-surface/80 border border-theme rounded p-2.5 flex items-center justify-between">
            <span class="text-muted text-[11px]">Rata-rata Gain</span>
            <span class="font-bold text-up">Rp {{ number_format($portfolio['avg_win'], 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface/80 border border-theme rounded p-2.5 flex items-center justify-between">
            <span class="text-muted text-[11px]">Rata-rata Loss</span>
            <span class="font-bold text-down">Rp {{ number_format($portfolio['avg_loss'], 0, ',', '.') }}</span>
        </div>
    </div>

    <!-- Main Content Area: Grid 3 Cols (2 Cols Holdings, 1 Col Allocation) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">

        <!-- Left 2 Cols: Posisi Terbuka (Open Holdings) -->
        <div class="lg:col-span-2 space-y-3">
            <div class="bg-surface border border-theme rounded-lg overflow-hidden">
                <div class="p-3 border-b border-theme flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-xs text-main">Portofolio Saham Aktif (Holdings)</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-panel border border-theme text-main">
                            {{ count($positions) }} Saham
                        </span>
                    </div>
                    <span class="text-[11px] text-muted">Valuasi Realtime MTM</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-mono tabular-nums">
                        <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                            <tr>
                                <th class="py-2 px-3">Emiten</th>
                                <th class="py-2 px-3 text-right">Volume</th>
                                <th class="py-2 px-3 text-right">Avg Buy</th>
                                <th class="py-2 px-3 text-right">Harga MTM</th>
                                <th class="py-2 px-3 text-right">Nilai Pasar</th>
                                <th class="py-2 px-3 text-right">Floating P&amp;L</th>
                                <th class="py-2 px-3 text-center">Bobot</th>
                                <th class="py-2 px-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-theme">
                            @forelse($positions as $pos)
                                <tr class="hover:bg-panel/40 transition-colors">
                                    <td class="py-2.5 px-3">
                                        <div class="flex items-center gap-2 font-sans">
                                            <a href="{{ route('stocks.show', $pos['symbol']) }}" class="font-bold text-main hover:text-brand transition-colors text-xs">
                                                {{ $pos['clean_symbol'] }}
                                            </a>
                                            <span class="px-1.5 py-0.5 text-[9px] rounded font-mono {{ $pos['trade_type'] === 'BUY' ? 'bg-up/10 text-up border border-up/20' : 'bg-down/10 text-down border border-down/20' }}">
                                                {{ $pos['trade_type'] }}
                                            </span>
                                            <span class="text-[9px] text-muted px-1 rounded bg-panel border border-theme hidden sm:inline">
                                                {{ $pos['data_source'] }}
                                            </span>
                                        </div>
                                        <div class="text-[10px] text-muted truncate max-w-[130px] font-sans">
                                            {{ $pos['name'] }}
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono">
                                        <div class="font-semibold text-main">{{ number_format($pos['lots'], 0, ',', '.') }} Lot</div>
                                        <div class="text-[10px] text-muted">{{ number_format($pos['shares'], 0, ',', '.') }} lembar</div>
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono">
                                        <div class="font-semibold text-main">{{ number_format($pos['entry_price'], 0, ',', '.') }}</div>
                                        <div class="text-[10px] text-muted">
                                            SL: {{ $pos['stop_loss'] ? number_format((float) $pos['stop_loss'], 0, ',', '.') : '-' }} &bull; TP: {{ $pos['take_profit'] ? number_format((float) $pos['take_profit'], 0, ',', '.') : '-' }}
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono font-bold text-main">
                                        {{ number_format($pos['current_price'], 0, ',', '.') }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono">
                                        <div class="font-semibold text-main">Rp {{ number_format($pos['market_value'], 0, ',', '.') }}</div>
                                        <div class="text-[10px] text-muted">Modal: Rp {{ number_format($pos['cost_basis'], 0, ',', '.') }}</div>
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono font-semibold {{ $pos['unrealized_pnl'] >= 0 ? 'text-up' : 'text-down' }}">
                                        <div>{{ $pos['unrealized_pnl'] >= 0 ? '+' : '' }}{{ $pos['unrealized_pnl_pct'] }}%</div>
                                        <div class="text-[10px] font-normal">
                                            {{ $pos['unrealized_pnl'] >= 0 ? '+' : '' }}Rp {{ number_format($pos['unrealized_pnl'], 0, ',', '.') }}
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-mono">
                                        <span class="px-1.5 py-0.5 rounded bg-panel border border-theme text-[10px] font-semibold text-main">
                                            {{ $pos['weight_pct'] }}%
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-sans">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <a href="{{ route('stocks.show', $pos['symbol']) }}" class="btn-icon p-1 rounded hover:bg-panel text-muted hover:text-main" title="Buka Chart Analisa">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                                                </svg>
                                            </a>
                                            <form action="{{ route('paper-trading.close', $pos['trade']->id) }}" method="POST" onsubmit="return confirm('Tutup posisi {{ $pos['clean_symbol'] }} sekarang?');">
                                                @csrf
                                                <input type="hidden" name="close_reason" value="MANUAL">
                                                <button type="submit" class="btn btn-danger text-[10px] py-0.5 px-2 btn-lift" title="Tutup Posisi">
                                                    Tutup
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="py-8 text-center text-xs text-muted font-sans">
                                        <div class="max-w-xs mx-auto space-y-2">
                                            <svg class="w-8 h-8 text-muted/50 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                                            </svg>
                                            <p>Belum ada saham terbuka di portofolio.</p>
                                            <button @click="openNewOrderModal = true" class="btn btn-primary text-xs btn-lift">
                                                Mulai Transaksi Saham
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Closed Trades History (Jurnal Trading Selesai) -->
            <div class="bg-surface border border-theme rounded-lg overflow-hidden">
                <div class="p-3 border-b border-theme flex items-center justify-between">
                    <span class="font-semibold text-xs text-main">Jurnal Transaksi Tertutup (Trade History)</span>
                    <span class="text-[11px] text-muted font-mono tabular-nums">{{ count($closedTrades) }} Transaksi Selesai</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-mono tabular-nums">
                        <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                            <tr>
                                <th class="py-2 px-3">Aset</th>
                                <th class="py-2 px-3 text-center">Tipe</th>
                                <th class="py-2 px-3 text-right">Entry</th>
                                <th class="py-2 px-3 text-right">Exit</th>
                                <th class="py-2 px-3 text-right">Hasil P&amp;L</th>
                                <th class="py-2 px-3 text-center">Alasan</th>
                                <th class="py-2 px-3 text-right">Waktu</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-theme">
                            @forelse($closedTrades as $trade)
                                @php
                                    $cleanSym = preg_replace('/\.JK$/i', '', $trade->stock?->symbol ?? 'UNKNOWN');
                                @endphp
                                <tr class="hover:bg-panel/40 transition-colors">
                                    <td class="py-2 px-3 font-sans">
                                        <span class="font-bold text-main">{{ $cleanSym }}</span>
                                        <span class="text-[10px] text-muted block">{{ number_format((float) ($trade->shares_count / 100), 0) }} Lot</span>
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        <span class="px-1.5 py-0.5 text-[9px] rounded font-semibold {{ $trade->trade_type === 'BUY' ? 'bg-up/10 text-up' : 'bg-down/10 text-down' }}">
                                            {{ $trade->trade_type }}
                                        </span>
                                    </td>
                                    <td class="py-2 px-3 text-right font-mono">{{ number_format((float) ($trade->entry_price ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2 px-3 text-right font-mono">{{ number_format((float) ($trade->exit_price ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2 px-3 text-right font-mono font-semibold {{ $trade->realized_pnl >= 0 ? 'text-up' : 'text-down' }}">
                                        <div>{{ $trade->realized_pnl >= 0 ? '+' : '' }}{{ $trade->realized_pnl_percent }}%</div>
                                        <div class="text-[10px] font-normal">
                                            {{ $trade->realized_pnl >= 0 ? '+' : '' }}Rp {{ number_format((float) ($trade->realized_pnl ?? 0), 0, ',', '.') }}
                                        </div>
                                    </td>
                                    <td class="py-2 px-3 text-center font-sans">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] bg-panel border border-theme text-muted">
                                            {{ $trade->close_reason }}
                                        </span>
                                    </td>
                                    <td class="py-2 px-3 text-right text-[10px] text-muted">
                                        {{ $trade->closed_at ? $trade->closed_at->format('d/m/Y H:i') : '-' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-4 text-center text-xs text-muted font-sans">
                                        Belum ada riwayat transaksi yang ditutup.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Right 1 Col: Alokasi Aset, Diversifikasi Sektor & Top Holdings -->
        <div class="space-y-3">
            <!-- Alokasi Sektoral -->
            <div class="bg-surface border border-theme rounded-lg p-3.5 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-xs text-main">Diversifikasi &amp; Alokasi Sektor</span>
                    <span class="text-[10px] text-muted font-mono">{{ count($sectorBreakdown) }} Sektor</span>
                </div>

                <div class="space-y-2.5">
                    @forelse($sectorBreakdown as $sec)
                        @php
                            $secPct = $portfolio['total_equity'] > 0 ? round(($sec['value'] / $portfolio['total_equity']) * 100, 1) : 0;
                        @endphp
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="font-medium text-main">{{ $sec['name'] }}</span>
                                <span class="font-mono tabular-nums text-muted">{{ $secPct }}% (Rp {{ number_format($sec['value'] / 1000000, 1) }}jt)</span>
                            </div>
                            <div class="w-full bg-panel h-1.5 rounded-full overflow-hidden">
                                <div class="bg-brand h-full rounded-full transition-all duration-300" style="width: {{ $secPct }}%"></div>
                            </div>
                        </div>
                    @empty
                        <div class="text-xs text-muted text-center py-3 font-sans">
                            Semua kapital berada dalam Kas Tunai.
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Panduan Manajemen Risiko -->
            <div class="bg-surface border border-theme rounded-lg p-3.5 space-y-2 text-xs">
                <span class="font-semibold text-main block">Aturan Pengelolaan Risiko Saham</span>
                <ul class="text-muted space-y-1.5 list-disc list-inside text-[11px] leading-relaxed">
                    <li>Maksimal alokasi per emiten: <strong>20%</strong> dari total ekuitas portofolio.</li>
                    <li>Batasi risiko per transaksi (Stop Loss): <strong>2% - 5%</strong> dari total modal.</li>
                    <li>Pertahankan rasio Risk to Reward minimal <strong>1 : 2</strong> sebelum membuka posisi.</li>
                    <li>Harga mark-to-market diperbarui otomatis dari live data feed IDX.</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Modal Order Baru Virtual -->
    <div 
        x-show="openNewOrderModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-3 bg-black/60 backdrop-blur-sm"
    >
        <div 
            @click.away="openNewOrderModal = false"
            class="bg-surface border border-theme rounded-lg shadow-2xl max-w-md w-full p-4 space-y-4"
        >
            <div class="flex items-center justify-between border-b border-theme pb-2.5">
                <h3 class="text-sm font-bold text-main">Order Saham Virtual Baru</h3>
                <button @click="openNewOrderModal = false" class="text-muted hover:text-main">&times;</button>
            </div>

            <form action="{{ route('paper-trading.store') }}" method="POST" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block text-muted text-[11px] mb-1 font-medium">Pilih Emiten Saham IDX</label>
                    <select name="stock_id" required class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-main focus:outline-none focus:border-brand">
                        <option value="">-- Pilih Emiten --</option>
                        @foreach($allStocks as $stock)
                            <option value="{{ $stock->id }}">
                                {{ preg_replace('/\.JK$/i', '', $stock->symbol) }} &mdash; {{ $stock->name }} ({{ $stock->last_price ? 'Rp ' . number_format((float) $stock->last_price, 0, ',', '.') : 'Harga Terkini' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-muted text-[11px] mb-1 font-medium">Tipe Order</label>
                        <select name="trade_type" class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-main font-semibold">
                            <option value="BUY">BUY (Beli Saham)</option>
                            <option value="SELL">SELL (Short/Jual)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-muted text-[11px] mb-1 font-medium">Jumlah Lot (1 Lot = 100 lbr)</label>
                        <input type="number" name="shares_count" min="1" value="10" required class="w-full bg-panel border border-theme rounded px-2.5 py-1.5 text-main font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-muted text-[11px] mb-1 font-medium">Harga Masuk</label>
                        <input type="number" step="1" name="entry_price" placeholder="Auto Realtime" class="w-full bg-panel border border-theme rounded px-2 py-1.5 text-main font-mono">
                    </div>

                    <div>
                        <label class="block text-muted text-[11px] mb-1 font-medium">Stop Loss (SL)</label>
                        <input type="number" step="1" name="stop_loss" placeholder="Harga SL" class="w-full bg-panel border border-theme rounded px-2 py-1.5 text-main font-mono">
                    </div>

                    <div>
                        <label class="block text-muted text-[11px] mb-1 font-medium">Take Profit (TP)</label>
                        <input type="number" step="1" name="take_profit" placeholder="Harga TP" class="w-full bg-panel border border-theme rounded px-2 py-1.5 text-main font-mono">
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2 border-t border-theme">
                    <button type="button" @click="openNewOrderModal = false" class="btn btn-secondary text-xs">
                        Batal
                    </button>
                    <button type="submit" class="btn btn-primary text-xs btn-lift">
                        Konfirmasi Order Virtual
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
