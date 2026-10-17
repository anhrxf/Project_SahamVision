@extends('layouts.app')

@section('title', 'Terminal Paper Trading — SahamVision Pro')

@section('content')
<div class="space-y-3" x-data="{ openNewOrderModal: false }">

    <!-- Header & Portfolio Summary -->
    <div class="space-y-2.5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
            <div>
                <h1 class="text-lg font-bold text-main tracking-tight">Terminal Paper Trading Virtual</h1>
                <p class="text-xs text-muted mt-0.5">Simulasi eksekusi transaksi portofolio virtual tanpa risiko kapital riil per 17 Oktober 2026.</p>
            </div>

            <div class="flex items-center gap-2">
                <form action="{{ route('paper-trading.reset') }}" method="POST" onsubmit="return confirm('Reset seluruh saldo dan transaksi portofolio?');">
                    @csrf
                    <button type="submit" class="btn btn-secondary text-xs">
                        Reset Modal
                    </button>
                </form>

                <button 
                    @click="openNewOrderModal = true"
                    class="btn btn-primary text-xs"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Order Baru</span>
                </button>
            </div>
        </div>

        <!-- Metric Cards Grid (Tabular Nums) -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 font-mono tabular-nums">
            <div class="bg-surface border border-theme rounded p-2.5">
                <span class="text-[10px] text-muted uppercase block">Total Nilai Ekuitas</span>
                <div class="text-lg font-bold text-main mt-0.5">
                    Rp {{ number_format($portfolio['total_equity'], 0, ',', '.') }}
                </div>
                <div class="text-xs font-semibold mt-0.5 {{ $portfolio['total_return_percent'] >= 0 ? 'text-up' : 'text-down' }}">
                    {{ $portfolio['total_return_percent'] >= 0 ? '+' : '' }}{{ $portfolio['total_return_percent'] }}% Return
                </div>
            </div>

            <div class="bg-surface border border-theme rounded p-2.5">
                <span class="text-[10px] text-muted uppercase block">Saldo Kas Tersedia</span>
                <div class="text-lg font-bold text-main mt-0.5">
                    Rp {{ number_format($portfolio['cash_balance'], 0, ',', '.') }}
                </div>
                <span class="text-[10px] text-muted block mt-0.5">Siap Dialokasikan</span>
            </div>

            <div class="bg-surface border border-theme rounded p-2.5">
                <span class="text-[10px] text-muted uppercase block">Floating PnL (Posisi Aktif)</span>
                <div class="text-lg font-bold {{ $portfolio['unrealized_pnl'] >= 0 ? 'text-up' : 'text-down' }} mt-0.5">
                    {{ $portfolio['unrealized_pnl'] >= 0 ? '+' : '' }}Rp {{ number_format($portfolio['unrealized_pnl'], 0, ',', '.') }}
                </div>
                <span class="text-[10px] text-muted block mt-0.5">{{ $portfolio['open_positions_count'] }} Posisi Terbuka</span>
            </div>

            <div class="bg-surface border border-theme rounded p-2.5">
                <span class="text-[10px] text-muted uppercase block">Realized Profit (Tertutup)</span>
                <div class="text-lg font-bold {{ $portfolio['realized_pnl'] >= 0 ? 'text-up' : 'text-down' }} mt-0.5">
                    {{ $portfolio['realized_pnl'] >= 0 ? '+' : '' }}Rp {{ number_format($portfolio['realized_pnl'], 0, ',', '.') }}
                </div>
                <span class="text-[10px] text-muted block mt-0.5">{{ $portfolio['closed_trades_count'] }} Transaksi Selesai</span>
            </div>
        </div>
    </div>

    <!-- Open Positions Section -->
    <div class="bg-surface border border-theme rounded overflow-hidden">
        <div class="p-2.5 border-b border-theme flex items-center justify-between text-xs">
            <span class="font-semibold text-main">Posisi Terbuka (Open Positions)</span>
            <span class="text-muted font-mono tabular-nums">{{ $openTrades->count() }} Posisi</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Aset</th>
                        <th class="py-2 px-3 text-center">Tipe</th>
                        <th class="py-2 px-3 text-right">Ukuran</th>
                        <th class="py-2 px-3 text-right">Harga Entry</th>
                        <th class="py-2 px-3 text-right">Harga Saat Ini</th>
                        <th class="py-2 px-3 text-center">Stop Loss / TP</th>
                        <th class="py-2 px-3 text-right">Floating PnL</th>
                        <th class="py-2 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/50 tabular-nums">
                    @forelse($openTrades as $trade)
                        <tr class="hover:bg-panel transition-colors">
                            <td class="py-2 px-3 font-sans">
                                <a href="{{ route('stocks.show', $trade->stock->clean_symbol) }}" class="font-bold text-main hover:text-brand font-mono">
                                    {{ $trade->stock->clean_symbol }}
                                </a>
                                <div class="text-[10px] text-muted truncate max-w-[130px]">{{ $trade->stock->name }}</div>
                            </td>
                            <td class="py-2 px-3 text-center">
                                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold uppercase {{ $trade->trade_type === 'BUY' ? 'text-up bg-up/10 border border-up/20' : 'text-down bg-down/10 border border-down/20' }}">
                                    {{ $trade->trade_type }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-right text-main">
                                {{ number_format($trade->shares_count) }}
                                <span class="text-[10px] text-muted">({{ $trade->stock->currency === 'IDR' ? round($trade->shares_count / 100) . ' lot' : 'units' }})</span>
                            </td>
                            <td class="py-2 px-3 text-right text-main">
                                {{ $trade->stock->currency === 'IDR' ? 'Rp ' . number_format($trade->entry_price, 0, ',', '.') : '$' . number_format($trade->entry_price, 2) }}
                            </td>
                            <td class="py-2 px-3 text-right font-semibold text-main">
                                {{ $trade->stock->formatted_price }}
                            </td>
                            <td class="py-2 px-3 text-center text-[11px]">
                                <span class="text-down">SL: {{ $trade->stop_loss ?: '-' }}</span> &bull; 
                                <span class="text-up">TP: {{ $trade->take_profit ?: '-' }}</span>
                            </td>
                            <td class="py-2 px-3 text-right font-semibold {{ $trade->unrealized_pnl >= 0 ? 'text-up' : 'text-down' }}">
                                <div>{{ $trade->unrealized_pnl >= 0 ? '+' : '' }}{{ $trade->unrealized_pnl_percent }}%</div>
                                <div class="text-[10px] font-normal text-muted">
                                    {{ $trade->unrealized_pnl >= 0 ? '+' : '' }}Rp {{ number_format($trade->unrealized_pnl, 0, ',', '.') }}
                                </div>
                            </td>
                            <td class="py-2 px-3 text-right font-sans">
                                <form action="{{ route('paper-trading.close', $trade->id) }}" method="POST" class="flex items-center justify-end gap-1">
                                    @csrf
                                    <select name="close_reason" class="text-[10px] bg-panel border border-theme rounded px-1 py-0.5 text-muted">
                                        <option value="MANUAL">MANUAL</option>
                                        <option value="TAKE_PROFIT">TAKE_PROFIT</option>
                                        <option value="CUT_LOSS">CUT_LOSS</option>
                                    </select>
                                    <button type="submit" class="btn btn-danger text-[11px] py-0.5 px-2">
                                        Jual
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-xs text-muted">
                                Belum ada posisi aktif saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Closed Trades History -->
    <div class="bg-surface border border-theme rounded overflow-hidden">
        <div class="p-2.5 border-b border-theme flex items-center justify-between text-xs">
            <span class="font-semibold text-main">Riwayat Transaksi Tertutup (Trade History)</span>
            <span class="text-muted font-mono tabular-nums">{{ $closedTrades->count() }} Transaksi Selesai</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Aset</th>
                        <th class="py-2 px-3 text-center">Tipe</th>
                        <th class="py-2 px-3 text-right">Entry</th>
                        <th class="py-2 px-3 text-right">Exit</th>
                        <th class="py-2 px-3 text-right">Hasil PnL</th>
                        <th class="py-2 px-3 text-right">Nominal Profit</th>
                        <th class="py-2 px-3 text-center">Alasan Exit</th>
                        <th class="py-2 px-3 text-right">Waktu Tutup</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/50 tabular-nums">
                    @forelse($closedTrades as $trade)
                        <tr class="hover:bg-panel transition-colors">
                            <td class="py-2 px-3 font-semibold text-main font-sans">
                                {{ $trade->stock->clean_symbol }}
                            </td>
                            <td class="py-2 px-3 text-center">
                                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold uppercase {{ $trade->trade_type === 'BUY' ? 'text-up bg-up/10 border border-up/20' : 'text-down bg-down/10 border border-down/20' }}">
                                    {{ $trade->trade_type }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-right text-muted">
                                {{ number_format($trade->entry_price, 2) }}
                            </td>
                            <td class="py-2 px-3 text-right text-muted">
                                {{ number_format($trade->exit_price, 2) }}
                            </td>
                            <td class="py-2 px-3 text-right font-semibold {{ $trade->realized_pnl >= 0 ? 'text-up' : 'text-down' }}">
                                {{ $trade->realized_pnl >= 0 ? '+' : '' }}{{ $trade->realized_pnl_percent }}%
                            </td>
                            <td class="py-2 px-3 text-right font-semibold {{ $trade->realized_pnl >= 0 ? 'text-up' : 'text-down' }}">
                                {{ $trade->realized_pnl >= 0 ? '+' : '' }}Rp {{ number_format($trade->realized_pnl, 0, ',', '.') }}
                            </td>
                            <td class="py-2 px-3 text-center text-[11px]">
                                <span class="px-1.5 py-0.2 rounded bg-panel text-muted border border-theme">
                                    {{ $trade->close_reason }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-right text-muted text-[11px]">
                                {{ $trade->closed_at?->format('d M Y, H:i') ?: '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-xs text-muted">
                                Belum ada riwayat transaksi yang ditutup.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Manual New Order Modal -->
    <div 
        x-show="openNewOrderModal" 
        x-cloak 
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
        @keydown.escape.window="openNewOrderModal = false"
    >
        <div class="bg-surface border border-theme rounded max-w-sm w-full p-4 shadow-xl space-y-3" @click.outside="openNewOrderModal = false">
            <div class="flex items-center justify-between pb-2 border-b border-theme">
                <h4 class="font-semibold text-main text-xs uppercase tracking-wider">Buka Posisi Baru</h4>
                <button @click="openNewOrderModal = false" class="text-muted hover:text-main">&times;</button>
            </div>

            <form action="{{ route('paper-trading.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <div>
                    <label class="block text-[11px] text-muted mb-1">Pilih Emiten / Aset</label>
                    <select name="stock_id" class="w-full bg-panel border border-theme rounded px-2.5 py-1 font-mono text-main focus:outline-none focus:border-brand">
                        @foreach($allStocks as $s)
                            <option value="{{ $s->id }}">{{ $s->clean_symbol }} — {{ $s->name }} ({{ $s->formatted_price }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[11px] text-muted mb-1">Tipe Order</label>
                        <select name="trade_type" class="w-full bg-panel border border-theme rounded px-2.5 py-1 font-mono text-main focus:outline-none focus:border-brand">
                            <option value="BUY">BUY (Beli Saham / Pair)</option>
                            <option value="SELL">SELL (Khusus Forex / Commodity)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] text-muted mb-1">Jumlah Lot / Unit</label>
                        <input type="number" name="shares_count" value="1000" class="w-full bg-panel border border-theme rounded px-2.5 py-1 font-mono text-main tabular-nums focus:outline-none focus:border-brand">
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="openNewOrderModal = false" class="btn btn-ghost text-xs">Batal</button>
                    <button type="submit" class="btn btn-primary text-xs shadow">Eksekusi Trade</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
