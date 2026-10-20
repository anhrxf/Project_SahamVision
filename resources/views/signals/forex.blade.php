@extends('layouts.app')

@section('title', 'Sinyal Forex & Komoditas — SahamVision Pro')

@section('content')
<div class="space-y-3">

    <!-- Header & Metric Summary Bar -->
    <div class="bg-surface border border-theme rounded p-3">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="inline-flex p-0.5 rounded-full bg-panel border border-theme text-xs">
                        <a href="{{ route('signals.index') }}" class="pill text-muted hover:text-main">Saham IDX</a>
                        <span class="pill active cursor-default">Forex &amp; Logam</span>
                    </span>
                    <span class="text-[10px] px-2 py-0.5 rounded font-semibold bg-blue-500/10 text-blue-400 border border-blue-500/20">Long / Short</span>
                </div>
                <h1 class="text-lg font-bold text-main tracking-tight">Sinyal Forex &amp; Logam Mulia</h1>
                <p class="text-xs text-muted mt-0.5">Sinyal teknikal pair forex dan logam mulia dengan pendekatan long/short, stop loss &amp; take profit dalam pips. <span class="text-brand font-medium">Bukan rekomendasi investasi.</span></p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('forex.index') }}" class="btn btn-primary text-xs">
                    Terminal Forex
                </a>
            </div>
        </div>

        <!-- Metric Strips -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 mt-3 pt-3 border-t border-theme text-xs">
            <div class="bg-panel p-2 rounded">
                <span class="text-muted block text-[11px]">Total Sinyal Aktif</span>
                <span class="text-sm font-bold text-main tabular-nums">{{ $performance['total_signals'] }}</span>
            </div>
            <div class="bg-panel p-2 rounded">
                <span class="text-muted block text-[11px]">Peluang BUY</span>
                <span class="text-sm font-bold text-emerald-500 tabular-nums">{{ $performance['strong_buys'] + $performance['buys'] }}</span>
            </div>
            <div class="bg-panel p-2 rounded">
                <span class="text-muted block text-[11px]">Peluang SELL</span>
                <span class="text-sm font-bold text-rose-500 tabular-nums">{{ $performance['strong_sells'] + $performance['sells'] }}</span>
            </div>
            <div class="bg-panel p-2 rounded">
                <span class="text-muted block text-[11px]">Pantau (Wait &amp; See)</span>
                <span class="text-sm font-bold text-amber-500 tabular-nums">{{ $performance['neutrals'] }}</span>
            </div>
            <div class="bg-panel p-2 rounded col-span-2 sm:col-span-1">
                <span class="text-muted block text-[11px]">Rata-rata Skor</span>
                <span class="text-sm font-bold text-accent tabular-nums">{{ $performance['avg_confidence'] }}/100</span>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-surface border border-theme rounded p-2.5">
        <form action="{{ route('signals.forex') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
            <div>
                <label class="block text-[11px] text-muted mb-1">Instrumen</label>
                <select name="category" onchange="this.form.submit()" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-medium focus:outline-none focus:border-brand">
                    <option value="all" {{ request('category') === 'all' || !request('category') ? 'selected' : '' }}>Semua (Forex + Logam)</option>
                    <option value="forex" {{ request('category') === 'forex' ? 'selected' : '' }}>Forex Pairs</option>
                    <option value="commodity" {{ request('category') === 'commodity' ? 'selected' : '' }}>Komoditas / Logam</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] text-muted mb-1">Tipe Sinyal</label>
                <select name="type" onchange="this.form.submit()" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-medium focus:outline-none focus:border-brand">
                    <option value="all" {{ request('type') === 'all' || !request('type') ? 'selected' : '' }}>Semua Sinyal</option>
                    <option value="STRONG BUY" {{ request('type') === 'STRONG BUY' ? 'selected' : '' }}>BUY KUAT</option>
                    <option value="BUY" {{ request('type') === 'BUY' ? 'selected' : '' }}>BUY</option>
                    <option value="SELL" {{ request('type') === 'SELL' ? 'selected' : '' }}>SELL</option>
                    <option value="STRONG SELL" {{ request('type') === 'STRONG SELL' ? 'selected' : '' }}>SELL KUAT</option>
                    <option value="NEUTRAL" {{ request('type') === 'NEUTRAL' ? 'selected' : '' }}>PANTAU</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] text-muted mb-1">Skor Konfluensi</label>
                <select name="min_accuracy" onchange="this.form.submit()" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-medium focus:outline-none focus:border-brand">
                    <option value="" {{ !request('min_accuracy') ? 'selected' : '' }}>Semua Skor</option>
                    <option value="75" {{ request('min_accuracy') === '75' ? 'selected' : '' }}>Skor &ge; 75</option>
                    <option value="85" {{ request('min_accuracy') === '85' ? 'selected' : '' }}>Skor &ge; 85</option>
                </select>
            </div>

            <div class="flex items-end">
                <a href="{{ route('signals.forex') }}" class="btn btn-secondary w-full text-center">
                    Reset Filter
                </a>
            </div>
        </form>
    </div>

    <!-- Signal Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
        @forelse($signals as $signal)
            <div class="bg-surface border border-theme rounded p-3 flex flex-col justify-between hover:border-brand transition-colors">
                <div>
                    <!-- Top Bar: Symbol, Badge, Confidence -->
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-1.5">
                                <a href="{{ route('forex.show', $signal->stock->symbol) }}" class="font-bold text-main hover:text-brand transition-colors text-sm">
                                    {{ $signal->stock->provider_symbol ?? $signal->stock->symbol }}
                                </a>
                                <span class="text-[10px] px-1.5 py-0.5 rounded uppercase font-semibold bg-panel text-muted border border-theme">
                                    {{ $signal->stock->currency_group ?? $signal->stock->category }}
                                </span>
                            </div>
                            <span class="text-[11px] text-muted block truncate max-w-[180px]">{{ $signal->stock->name }}</span>
                        </div>
                        <div class="text-right">
                            <span class="px-2 py-0.5 rounded text-[11px] font-bold tracking-wide {{ $signal->signal_badge_class }}">
                                {{ $signal->signal_label }}
                            </span>
                            <span class="block text-[10px] text-muted mt-0.5" title="Skor gabungan indikator, bukan probabilitas profit">
                                Skor: {{ $signal->confidence_score }}/100
                            </span>
                        </div>
                    </div>

                    <!-- Price Info -->
                    <div class="mt-2.5 p-2 bg-panel rounded flex items-center justify-between text-xs">
                        <span class="text-muted">Harga Pasar:</span>
                        <div class="text-right">
                            <span class="font-bold text-main tabular-nums">
                                {{ number_format($signal->stock->current_price, $signal->stock->pip_size < 0.001 ? 4 : 2, ',', '.') }}
                            </span>
                            <span class="text-[10px] ml-1 {{ $signal->stock->change_percent >= 0 ? 'text-emerald-500' : 'text-rose-500' }} tabular-nums">
                                {{ $signal->stock->change_percent >= 0 ? '+' : '' }}{{ number_format($signal->stock->change_percent, 2) }}%
                            </span>
                        </div>
                    </div>

                    <!-- Trade Setup: Levels -->
                    @if(in_array($signal->signal_type, ['BUY', 'STRONG BUY', 'SELL', 'STRONG SELL']))
                        <div class="mt-2.5 space-y-1.5 text-xs">
                            <div class="flex justify-between items-center py-1 border-b border-theme/50">
                                <span class="text-muted text-[11px]">ENTRY AREA</span>
                                <span class="font-medium text-main tabular-nums">
                                    {{ $signal->entry_price ? number_format($signal->entry_price, $signal->stock->pip_size < 0.001 ? 4 : 2, ',', '.') : '-' }}
                                </span>
                            </div>
                            <div class="flex justify-between items-center py-1 border-b border-theme/50">
                                <span class="text-rose-500 text-[11px] font-medium">STOP LOSS</span>
                                <span class="font-medium text-rose-500 tabular-nums">
                                    {{ $signal->stop_loss ? number_format($signal->stop_loss, $signal->stock->pip_size < 0.001 ? 4 : 2, ',', '.') : '-' }}
                                </span>
                            </div>
                            <div class="flex justify-between items-center py-1 border-b border-theme/50">
                                <span class="text-emerald-500 text-[11px] font-medium">TARGET TP 1</span>
                                <span class="font-medium text-emerald-500 tabular-nums">
                                    {{ $signal->take_profit_1 ? number_format($signal->take_profit_1, $signal->stock->pip_size < 0.001 ? 4 : 2, ',', '.') : '-' }}
                                </span>
                            </div>
                            @if($signal->take_profit_2)
                            <div class="flex justify-between items-center py-1">
                                <span class="text-emerald-500 text-[11px] font-medium">TARGET TP 2</span>
                                <span class="font-medium text-emerald-500 tabular-nums">
                                    {{ number_format($signal->take_profit_2, $signal->stock->pip_size < 0.001 ? 4 : 2, ',', '.') }}
                                </span>
                            </div>
                            @endif
                        </div>
                    @else
                        <div class="mt-2.5 p-3 bg-panel rounded text-center">
                            <p class="text-xs text-muted">Belum ada setup trading yang valid.</p>
                            <span class="text-[10px] text-muted/70 block mt-0.5">Kondisi pasar belum memenuhi konfluensi indikator.</span>
                        </div>
                    @endif

                    <!-- Analysis Rationale -->
                    @if($signal->rationale)
                        <div class="mt-2.5 text-[11px] text-muted bg-panel p-2 rounded">
                            <span class="font-medium text-main block mb-0.5">Analisis:</span>
                            <p class="leading-relaxed line-clamp-2">{{ $signal->rationale }}</p>
                        </div>
                    @endif
                </div>

                <!-- Footer Action -->
                <div class="mt-3 pt-2.5 border-t border-theme flex items-center justify-between text-xs">
                    <span class="text-[10px] text-muted">
                        {{ $signal->generated_at ? \Carbon\Carbon::parse($signal->generated_at)->diffForHumans() : 'Baru saja' }}
                    </span>
                    <a href="{{ route('forex.show', $signal->stock->symbol) }}" class="btn btn-secondary text-xs">
                        Buka Terminal &rarr;
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full bg-surface border border-theme rounded p-8 text-center">
                <p class="text-sm text-muted">Tidak ada sinyal forex yang sesuai dengan filter.</p>
                <a href="{{ route('signals.forex') }}" class="btn btn-secondary text-xs mt-3">Reset Filter</a>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    <div class="mt-3">
        {{ $signals->links() }}
    </div>

</div>
@endsection
