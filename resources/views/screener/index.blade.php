@extends('layouts.app')

@section('title', 'Screener Saham — SahamVision Pro')

@section('content')
<div class="space-y-3">

    <!-- Header & Presets -->
    <div class="bg-surface border border-theme rounded p-3 space-y-2.5">
        <div>
            <h1 class="text-lg font-bold text-main tracking-tight">Screener &amp; Pemindai Saham (Gaya Stockbit)</h1>
            <p class="text-xs text-muted">Saring pergerakan 72 emiten dan instrumen global dengan preset sinyal teknikal dan bandarmologi.</p>
        </div>

        <div class="flex flex-wrap gap-1.5 text-xs">
            <a href="{{ route('screener.index', ['preset' => 'ALL', 'category' => $category]) }}" class="px-2.5 py-1 rounded transition-colors {{ $preset === 'ALL' ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'bg-panel text-muted hover:text-main border border-theme' }}">
                Semua Saham
            </a>
            <a href="{{ route('screener.index', ['preset' => 'GOLDEN_CROSS', 'category' => $category]) }}" class="px-2.5 py-1 rounded transition-colors flex items-center gap-1 {{ $preset === 'GOLDEN_CROSS' ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'bg-panel text-muted hover:text-main border border-theme' }}">
                <span>Golden Cross (EMA 20/50)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'RSI_OVERSOLD', 'category' => $category]) }}" class="px-2.5 py-1 rounded transition-colors flex items-center gap-1 {{ $preset === 'RSI_OVERSOLD' ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'bg-panel text-muted hover:text-main border border-theme' }}">
                <span>RSI Oversold (&lt;35)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'BANDAR_ACCUMULATION', 'category' => $category]) }}" class="px-2.5 py-1 rounded transition-colors flex items-center gap-1 {{ $preset === 'BANDAR_ACCUMULATION' ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'bg-panel text-muted hover:text-main border border-theme' }}">
                <span>Akumulasi Bandar (Whale Inflow)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'HIGH_ACCURACY', 'category' => $category]) }}" class="px-2.5 py-1 rounded transition-colors flex items-center gap-1 {{ $preset === 'HIGH_ACCURACY' ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'bg-panel text-muted hover:text-main border border-theme' }}">
                <span>Akurasi Tertinggi (&ge; 85%)</span>
            </a>
        </div>
    </div>

    <!-- Screener Table -->
    <div class="bg-surface border border-theme rounded overflow-hidden">
        <div class="p-2.5 border-b border-theme flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="text-muted font-mono">Ditemukan <strong class="text-main tabular-nums">{{ $stocks->count() }}</strong> instrumen per 17 Oktober 2026</span>
            <div class="flex items-center gap-1 font-mono text-[11px]">
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'all']) }}" class="px-2 py-0.5 rounded {{ $category === 'all' ? 'bg-panel text-main font-semibold' : 'text-muted hover:text-main' }}">Semua</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'idx']) }}" class="px-2 py-0.5 rounded {{ $category === 'idx' ? 'bg-panel text-main font-semibold' : 'text-muted hover:text-main' }}">IDX RI</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'us_stock']) }}" class="px-2 py-0.5 rounded {{ $category === 'us_stock' ? 'bg-panel text-main font-semibold' : 'text-muted hover:text-main' }}">US Stocks</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'crypto']) }}" class="px-2 py-0.5 rounded {{ $category === 'crypto' ? 'bg-panel text-main font-semibold' : 'text-muted hover:text-main' }}">Crypto &amp; Emas</a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Simbol &amp; Emiten</th>
                        <th class="py-2 px-3 text-right">Harga Terakhir</th>
                        <th class="py-2 px-3 text-right">Perubahan (%)</th>
                        <th class="py-2 px-3 text-center">Bandarmologi</th>
                        <th class="py-2 px-3 text-center">Sinyal Konfluensi</th>
                        <th class="py-2 px-3 text-right">Akurasi</th>
                        <th class="py-2 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/50 tabular-nums">
                    @forelse($stocks as $stock)
                        <tr class="hover:bg-panel transition-colors">
                            <td class="py-2 px-3 font-sans">
                                <a href="{{ route('stocks.show', $stock->clean_symbol) }}" class="font-bold text-main hover:text-brand font-mono">
                                    {{ $stock->clean_symbol }}
                                </a>
                                <div class="text-[10px] text-muted truncate max-w-[180px]">{{ $stock->name }}</div>
                            </td>
                            <td class="py-2 px-3 text-right font-semibold text-main">
                                {{ $stock->formatted_price }}
                            </td>
                            <td class="py-2 px-3 text-right font-semibold {{ $stock->change_percent >= 0 ? 'text-up' : 'text-down' }}">
                                {{ $stock->change_percent >= 0 ? '+' : '' }}{{ $stock->change_percent }}%
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($stock->foreign_net_flow > 10000000000)
                                    <span class="text-up font-semibold text-[11px]">&bull; Akumulasi</span>
                                @elseif($stock->foreign_net_flow < -10000000000)
                                    <span class="text-down font-semibold text-[11px]">&bull; Distribusi</span>
                                @else
                                    <span class="text-muted text-[11px]">&bull; Netral</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($stock->latestSignal)
                                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold uppercase {{ $stock->latestSignal->signal_type === 'STRONG BUY' || $stock->latestSignal->signal_type === 'BUY' ? 'text-up bg-up/10 border border-up/20' : 'text-down bg-down/10 border border-down/20' }}">
                                        {{ $stock->latestSignal->signal_type }}
                                    </span>
                                @else
                                    <span class="text-muted text-[11px]">-</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-right font-semibold text-up">
                                {{ $stock->accuracy_rating }}%
                            </td>
                            <td class="py-2 px-3 text-right font-sans">
                                <a href="{{ route('stocks.show', $stock->clean_symbol) }}" class="px-2 py-0.5 rounded bg-panel hover:bg-main text-muted hover:text-main text-[11px] font-semibold transition-colors border border-theme">
                                    Chart &rarr;
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-muted">
                                Tidak ada data saham yang memenuhi kriteria filter saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
