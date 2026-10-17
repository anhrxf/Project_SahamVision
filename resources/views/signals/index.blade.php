@extends('layouts.app')

@section('title', 'Pusat Sinyal Trading Presisi Tinggi — SahamVision Pro')

@section('content')
<div class="space-y-3">

    <!-- Header & Metric Summary Bar -->
    <div class="bg-surface border border-theme rounded p-3">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-bold text-main tracking-tight">Pusat Sinyal Konfluensi</h1>
                <p class="text-xs text-muted mt-0.5">Sinyal terkonfirmasi berdasarkan EMA Ribbon, RSI Divergence, dan akumulasi modal institusional. <span class="text-brand font-medium">Bukan rekomendasi investasi.</span></p>
            </div>

            <!-- Metrics Strip -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 bg-panel p-2 rounded border border-theme font-mono text-center text-xs tabular-nums">
                <div>
                    <div class="text-base font-bold text-up">{{ $performance['historical_winrate'] }}%</div>
                    <div class="text-[10px] text-muted uppercase">Historical Winrate</div>
                </div>
                <div class="border-l border-theme">
                    <div class="text-base font-bold text-brand">{{ $performance['avg_rrr'] }}</div>
                    <div class="text-[10px] text-muted uppercase">Rata-rata RRR</div>
                </div>
                <div class="border-l border-theme">
                    <div class="text-base font-bold text-main">{{ $performance['avg_confidence'] }}%</div>
                    <div class="text-[10px] text-muted uppercase">Avg Confidence</div>
                </div>
                <div class="border-l border-theme">
                    <div class="text-base font-bold text-up">{{ $performance['strong_buys'] }}</div>
                    <div class="text-[10px] text-muted uppercase">Strong Buys</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-surface border border-theme rounded p-2.5">
        <form action="{{ route('signals.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
            <div>
                <label class="block text-[11px] text-muted mb-1">Instrumen Pasar</label>
                <select name="category" onchange="this.form.submit()" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-medium focus:outline-none focus:border-brand">
                    <option value="all" {{ request('category') === 'all' ? 'selected' : '' }}>Semua Pasar</option>
                    <option value="idx" {{ request('category') === 'idx' ? 'selected' : '' }}>Saham Indonesia (IDX/BEI)</option>
                    <option value="forex" {{ request('category') === 'forex' ? 'selected' : '' }}>Pasar Forex</option>
                    <option value="commodity" {{ request('category') === 'commodity' ? 'selected' : '' }}>Komoditas &amp; Logam</option>
                    <option value="us_stock" {{ request('category') === 'us_stock' ? 'selected' : '' }}>Saham Global / US</option>
                    <option value="crypto" {{ request('category') === 'crypto' ? 'selected' : '' }}>Crypto</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] text-muted mb-1">Tipe Sinyal</label>
                <select name="type" onchange="this.form.submit()" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-medium focus:outline-none focus:border-brand">
                    <option value="all" {{ request('type') === 'all' ? 'selected' : '' }}>Semua Sinyal</option>
                    <option value="STRONG BUY" {{ request('type') === 'STRONG BUY' ? 'selected' : '' }}>STRONG BUY (BELI KUAT)</option>
                    <option value="BUY" {{ request('type') === 'BUY' ? 'selected' : '' }}>BUY (BELI)</option>
                    <option value="NEUTRAL" {{ request('type') === 'NEUTRAL' ? 'selected' : '' }}>NEUTRAL (PANTAU)</option>
                    <option value="AVOID" {{ request('type') === 'AVOID' ? 'selected' : '' }}>AVOID (HINDARI)</option>
                    <option value="SELL" {{ request('type') === 'SELL' ? 'selected' : '' }}>SELL (Forex/Commodity)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] text-muted mb-1">Skor Konfluensi</label>
                <select name="min_accuracy" onchange="this.form.submit()" class="w-full bg-panel border border-theme rounded px-2.5 py-1 text-main font-medium focus:outline-none focus:border-brand">
                    <option value="" {{ !request('min_accuracy') ? 'selected' : '' }}>Semua Skor</option>
                    <option value="75" {{ request('min_accuracy') === '75' ? 'selected' : '' }}>Skor &ge; 75</option>
                    <option value="85" {{ request('min_accuracy') === '85' ? 'selected' : '' }}>Skor &ge; 85 (Konfluensi Kuat)</option>
                    <option value="90" {{ request('min_accuracy') === '90' ? 'selected' : '' }}>Skor &ge; 90 (Institusional)</option>
                </select>
            </div>

            <div class="flex items-end">
                <a href="{{ route('signals.index') }}" class="btn btn-secondary w-full text-center">
                    Reset Filter
                </a>
            </div>
        </form>
    </div>

    <!-- Signals Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5">
        @forelse($signals as $signal)
            <div class="bg-surface border border-theme hover:border-brand/50 rounded p-3 transition-all flex flex-col justify-between">
                <div class="space-y-2.5">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="flex items-center gap-1.5">
                                <button 
                                    type="button"
                                    @click.stop="$store.watchlist.toggle('{{ $signal->stock->clean_symbol }}')"
                                    :aria-label="$store.watchlist.has('{{ $signal->stock->clean_symbol }}') ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                    :title="$store.watchlist.has('{{ $signal->stock->clean_symbol }}') ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                    class="min-w-[32px] min-h-[32px] w-8 h-8 flex items-center justify-center p-1 rounded hover:bg-theme/40 text-muted transition-colors flex-shrink-0"
                                >
                                    <svg class="w-4 h-4 transition-colors"
                                         :class="$store.watchlist.has('{{ $signal->stock->clean_symbol }}') ? 'text-amber-400 fill-amber-400' : 'text-muted fill-none hover:text-main'"
                                         viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" 
                                              d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                                    </svg>
                                </button>
                                <a href="{{ route('stocks.show', $signal->stock->clean_symbol) }}" class="text-sm font-bold text-main hover:text-brand font-mono">
                                    {{ $signal->stock->clean_symbol }}
                                </a>
                                <span class="text-[9px] px-1 rounded uppercase font-mono bg-panel text-muted border border-theme">
                                    {{ $signal->stock->category }}
                                </span>
                            </div>
                            <div class="text-[11px] text-muted truncate max-w-[170px] mt-0.5">{{ $signal->stock->name }}</div>
                        </div>

                        <div class="text-right">
                            <span class="inline-block px-1.5 py-0.2 rounded text-[10px] font-bold uppercase font-mono {{ $signal->signal_type === 'STRONG BUY' || $signal->signal_type === 'BUY' ? 'text-up bg-up/10 border border-up/20' : 'text-down bg-down/10 border border-down/20' }}">
                                {{ $signal->signal_type }}
                            </span>
                            <div class="text-[11px] font-mono font-semibold text-up mt-0.5 tabular-nums" title="Skor gabungan indikator, bukan probabilitas profit">
                                Skor: {{ $signal->confidence_score }}/100
                            </div>
                        </div>
                    </div>

                    <!-- Trade Numbers Box (Tabular Nums) -->
                    <div class="grid grid-cols-3 gap-1 bg-panel p-2 rounded border border-theme font-mono text-center text-xs tabular-nums">
                        <div>
                            <span class="text-[10px] text-muted uppercase block">Entry</span>
                            <span class="font-semibold text-main mt-0.5 block">
                                {{ $signal->stock->currency === 'IDR' ? number_format($signal->entry_price, 0, ',', '.') : '$' . number_format($signal->entry_price, 2) }}
                            </span>
                        </div>
                        <div class="border-x border-theme">
                            <span class="text-[10px] text-down uppercase block">Stop Loss</span>
                            <span class="font-semibold text-down mt-0.5 block">
                                {{ $signal->stock->currency === 'IDR' ? number_format($signal->stop_loss, 0, ',', '.') : '$' . number_format($signal->stop_loss, 2) }}
                            </span>
                        </div>
                        <div>
                            <span class="text-[10px] text-up uppercase block">Target TP2</span>
                            <span class="font-semibold text-up mt-0.5 block">
                                {{ $signal->stock->currency === 'IDR' ? number_format($signal->take_profit_2, 0, ',', '.') : '$' . number_format($signal->take_profit_2, 2) }}
                            </span>
                        </div>
                    </div>

                    <!-- Confluence Checklist -->
                    <div class="flex flex-wrap gap-1">
                        @foreach(array_slice($signal->confluence_factors ?? [], 0, 2) as $factor)
                            <span class="text-[10px] px-1.5 py-0.2 rounded bg-panel text-muted border border-theme">
                                &check; {{ $factor['name'] }}
                            </span>
                        @endforeach
                    </div>

                    <div class="text-[11px] text-muted leading-snug bg-panel p-2 rounded border border-theme">
                        {{ $signal->notes }}
                    </div>
                </div>

                <div class="mt-2.5 pt-2 border-t border-theme flex items-center justify-between text-xs font-mono">
                    <span class="text-muted">RRR: <strong class="text-brand">1 : {{ $signal->risk_reward_ratio }}</strong></span>
                    <a href="{{ route('stocks.show', $signal->stock->clean_symbol) }}" class="text-brand hover:underline font-semibold flex items-center gap-1 text-[11px]">
                        <span>Buka Chart</span>
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                        </svg>
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full bg-surface border border-theme rounded p-8 text-center space-y-2">
                <p class="text-xs text-muted">Tidak ada sinyal yang sesuai dengan kriteria filter saat ini.</p>
                <a href="{{ route('signals.index') }}" class="btn btn-primary inline-flex text-xs">
                    Reset Filter
                </a>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    <div class="mt-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div class="text-[11px] text-muted italic">
            * Bukan rekomendasi investasi. Semua data dan sinyal berbasis model analisis teknikal semata.
        </div>
        <div>
            {{ $signals->links() }}
        </div>
    </div>

</div>
@endsection
