@extends('layouts.app')

@section('title', 'Backtester Strategi Trading — SahamVision Pro')

@section('content')
<div class="space-y-3">

    <!-- Header & Config Bar -->
    <div class="bg-surface border border-theme rounded p-3 space-y-2.5">
        <div>
            <h1 class="text-lg font-bold text-main tracking-tight">Simulator &amp; Backtester Kuantitatif</h1>
            <p class="text-xs text-muted">Verifikasi performa matematis algoritma trading pada data historis hingga 360 hari per 17 Oktober 2026.</p>
        </div>

        <form action="{{ route('backtest.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
            <div>
                <label class="block text-[11px] text-muted mb-1">Pilih Saham</label>
                <select name="symbol" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-mono focus:outline-none focus:border-brand">
                    @foreach($stocks as $s)
                        <option value="{{ $s->symbol }}" {{ $selectedStock->symbol === $s->symbol ? 'selected' : '' }}>
                            {{ $s->clean_symbol }} — {{ $s->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] text-muted mb-1">Strategi Trading</label>
                <select name="strategy" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-semibold focus:outline-none focus:border-brand">
                    <option value="CONFLUENCE_PRO" {{ $selectedStrategy === 'CONFLUENCE_PRO' ? 'selected' : '' }}>Confluence Pro (Multi-Factor AI)</option>
                    <option value="EMA_GOLDEN_CROSS" {{ $selectedStrategy === 'EMA_GOLDEN_CROSS' ? 'selected' : '' }}>EMA 20/50 Golden Cross</option>
                    <option value="RSI_OVERSOLD" {{ $selectedStrategy === 'RSI_OVERSOLD' ? 'selected' : '' }}>RSI Oversold Rebound (&lt;30)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] text-muted mb-1">Periode Uji Historis</label>
                <select name="period" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main focus:outline-none focus:border-brand">
                    <option value="90" {{ $selectedPeriod == 90 ? 'selected' : '' }}>90 Hari (3 Bulan)</option>
                    <option value="180" {{ $selectedPeriod == 180 ? 'selected' : '' }}>180 Hari (6 Bulan)</option>
                    <option value="360" {{ $selectedPeriod == 360 ? 'selected' : '' }}>360 Hari (1 Tahun)</option>
                </select>
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full px-3 py-1 rounded bg-brand hover:bg-brand-hover text-white font-semibold transition-colors flex items-center justify-center gap-1.5 shadow">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Jalankan Backtest</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Backtest Performance Results (Tabular Nums) -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 font-mono tabular-nums">
        <div class="bg-surface border border-theme rounded p-2.5">
            <span class="text-[10px] text-muted uppercase block">Win Rate Teruji</span>
            <div class="text-lg font-bold text-up mt-0.5">
                {{ $results['win_rate_percent'] }}%
            </div>
            <span class="text-[10px] text-muted block mt-0.5">
                {{ $results['winning_trades'] }} Win / {{ $results['losing_trades'] }} Loss
            </span>
        </div>

        <div class="bg-surface border border-theme rounded p-2.5">
            <span class="text-[10px] text-muted uppercase block">Profit Factor</span>
            <div class="text-lg font-bold text-brand mt-0.5">
                {{ $results['profit_factor'] }}x
            </div>
            <span class="text-[10px] text-muted block mt-0.5">Gross Profit / Loss</span>
        </div>

        <div class="bg-surface border border-theme rounded p-2.5">
            <span class="text-[10px] text-muted uppercase block">Max Drawdown</span>
            <div class="text-lg font-bold text-down mt-0.5">
                -{{ $results['max_drawdown_percent'] }}%
            </div>
            <span class="text-[10px] text-muted block mt-0.5">Penurunan modal maksimal</span>
        </div>

        <div class="bg-surface border border-theme rounded p-2.5">
            <span class="text-[10px] text-muted uppercase block">Net Profit Return</span>
            <div class="text-lg font-bold {{ $results['net_profit_percent'] >= 0 ? 'text-up' : 'text-down' }} mt-0.5">
                {{ $results['net_profit_percent'] >= 0 ? '+' : '' }}{{ $results['net_profit_percent'] }}%
            </div>
            <span class="text-[10px] text-muted block mt-0.5">Saldo: Rp {{ number_format($results['final_balance'], 0, ',', '.') }}</span>
        </div>
    </div>

    <!-- Equity Curve Chart -->
    <div class="bg-surface border border-theme rounded p-3 space-y-2">
        <div class="flex items-center justify-between pb-1.5 border-b border-theme text-xs">
            <span class="font-semibold text-main">Kurva Pertumbuhan Ekuitas (Equity Curve)</span>
            <span class="text-muted font-mono tabular-nums">Modal Awal Rp 100.000.000</span>
        </div>

        <div class="h-60 w-full">
            <canvas id="equityChart"></canvas>
        </div>
    </div>

    <!-- Trade-by-Trade Logs Table -->
    <div class="bg-surface border border-theme rounded overflow-hidden">
        <div class="p-2.5 border-b border-theme flex items-center justify-between text-xs">
            <span class="font-semibold text-main">Buku Jurnal Transaksi Historis</span>
            <span class="text-muted font-mono tabular-nums">{{ count($results['trades']) }} Transaksi</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Tgl Entry</th>
                        <th class="py-2 px-3">Tgl Exit</th>
                        <th class="py-2 px-3 text-center">Tipe</th>
                        <th class="py-2 px-3 text-right">Entry</th>
                        <th class="py-2 px-3 text-right">Exit</th>
                        <th class="py-2 px-3 text-right">Hasil PnL</th>
                        <th class="py-2 px-3 text-right">Profit Nominal</th>
                        <th class="py-2 px-3 text-center">Status / Alasan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/50 tabular-nums">
                    @forelse($results['trades'] as $t)
                        <tr class="hover:bg-panel transition-colors">
                            <td class="py-2 px-3 text-muted">{{ $t['entry_date'] }}</td>
                            <td class="py-2 px-3 text-muted">{{ $t['exit_date'] }}</td>
                            <td class="py-2 px-3 text-center">
                                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold uppercase text-up bg-up/10 border border-up/20">
                                    {{ $t['type'] }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-right text-main font-semibold">
                                {{ number_format($t['entry_price'], 2) }}
                            </td>
                            <td class="py-2 px-3 text-right text-main font-semibold">
                                {{ number_format($t['exit_price'], 2) }}
                            </td>
                            <td class="py-2 px-3 text-right font-semibold {{ $t['pnl_percent'] >= 0 ? 'text-up' : 'text-down' }}">
                                {{ $t['pnl_percent'] >= 0 ? '+' : '' }}{{ $t['pnl_percent'] }}%
                            </td>
                            <td class="py-2 px-3 text-right font-semibold {{ $t['profit_nominal'] >= 0 ? 'text-up' : 'text-down' }}">
                                {{ $t['profit_nominal'] >= 0 ? '+' : '' }}Rp {{ number_format($t['profit_nominal'], 0, ',', '.') }}
                            </td>
                            <td class="py-2 px-3 text-center text-[11px]">
                                <span class="px-1.5 py-0.2 rounded {{ $t['is_win'] ? 'text-up bg-up/10 border border-up/20' : 'text-down bg-down/10 border border-down/20' }}">
                                    {{ $t['reason'] }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-xs text-muted">
                                Tidak ada transaksi yang tereksekusi pada parameter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const ctx = document.getElementById('equityChart');
        if (!ctx) return;

        const isDark = document.documentElement.classList.contains('dark');
        const curve = @json($results['equity_curve']);
        const labels = curve.map(c => c.date);
        const balances = curve.map(c => c.balance);

        const chart = new Chart(ctx.getContext('2d'), {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Saldo Ekuitas (Rp)',
                    data: balances,
                    borderColor: '#089981',
                    backgroundColor: 'rgba(8, 153, 129, 0.08)',
                    fill: true,
                    tension: 0.15,
                    borderWidth: 2,
                    pointRadius: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        grid: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' },
                        ticks: { color: '#787B86', maxTicksLimit: 8, font: { family: 'Inter, sans-serif', size: 10 } }
                    },
                    y: {
                        grid: { color: isDark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)' },
                        ticks: {
                            color: '#787B86',
                            font: { family: 'Inter, sans-serif', size: 10 },
                            callback: function (val) { return 'Rp ' + (val / 1000000) + ' Jt'; }
                        }
                    }
                },
                plugins: { legend: { display: false } }
            }
        });

        window.addEventListener('theme-changed', (e) => {
            const dark = e.detail.isDark;
            chart.options.scales.x.grid.color = dark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)';
            chart.options.scales.y.grid.color = dark ? 'rgba(42, 46, 57, 0.4)' : 'rgba(224, 227, 235, 0.6)';
            chart.update();
        });
    });
</script>
@endpush
