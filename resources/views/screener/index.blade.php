@extends('layouts.app')

@section('title', 'Screener Saham & Forex Pilihan Investasi — SahamVision Pro')

@section('content')
<div class="space-y-3">

    <!-- Header & Presets -->
    <div class="bg-surface border border-theme rounded p-3 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-lg font-bold text-main tracking-tight">Screener Saham &amp; Forex Pilihan Investasi</h1>
                <p class="text-xs text-muted">Menyaring instrumen likuid dan berkinerja tinggi yang siap diinvestasikan, disinkronkan dengan data pasar tertunda ~15 mnt.</p>
            </div>
            <div class="flex items-center gap-2">
                @if(($marketStatus['badge'] ?? '') === 'Tertunda ~15 mnt')
                    <span class="px-2 py-0.5 rounded text-[10px] bg-amber-500/10 text-amber-400 border border-amber-500/20 font-medium">Tertunda ~15 mnt</span>
                @else
                    <span class="px-2 py-0.5 rounded text-[10px] bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-medium">Terverifikasi</span>
                @endif
                <span class="text-[11px] text-muted font-mono tabular-nums">{{ now()->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5 text-xs">
            <a href="{{ route('screener.index', ['preset' => 'TOP_PICKS', 'category' => $category]) }}" class="pill {{ in_array($preset, ['TOP_PICKS', 'ALL']) ? 'pill-active' : 'pill-inactive' }}">
                <span>Pilihan Utama</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'BUY_SIGNALS', 'category' => $category]) }}" class="pill {{ $preset === 'BUY_SIGNALS' ? 'pill-active' : 'pill-inactive' }}">
                <span>Sinyal Beli</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'BLUE_CHIPS', 'category' => $category]) }}" class="pill {{ $preset === 'BLUE_CHIPS' ? 'pill-active' : 'pill-inactive' }}">
                <span>Blue Chips (Papan Utama)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'BANDAR_ACCUMULATION', 'category' => $category]) }}" class="pill {{ $preset === 'BANDAR_ACCUMULATION' ? 'pill-active' : 'pill-inactive' }}">
                <span>Akumulasi Bandar / Asing</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'GOLDEN_CROSS', 'category' => $category]) }}" class="pill {{ $preset === 'GOLDEN_CROSS' ? 'pill-active' : 'pill-inactive' }}">
                <span>Golden Cross (EMA 20/50)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'RSI_OVERSOLD', 'category' => $category]) }}" class="pill {{ $preset === 'RSI_OVERSOLD' ? 'pill-active' : 'pill-inactive' }}">
                <span>Rebound Oversold (&lt;40)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'DIVIDEND_VALUE', 'category' => $category]) }}" class="pill {{ $preset === 'DIVIDEND_VALUE' ? 'pill-active' : 'pill-inactive' }}">
                <span>Valuasi Murah (PER &amp; PBV)</span>
            </a>
            <a href="{{ route('screener.index', ['preset' => 'HIGH_ACCURACY', 'category' => $category]) }}" class="pill {{ $preset === 'HIGH_ACCURACY' ? 'pill-active' : 'pill-inactive' }}">
                <span>Skor Konfluensi Tertinggi (&ge; 80)</span>
            </a>
        </div>
    </div>

    <!-- Screener Table -->
    <div class="bg-surface border border-theme rounded overflow-hidden">
        <div class="p-2.5 border-b border-theme flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="text-muted font-mono">Ditemukan <strong class="text-main tabular-nums">{{ $stocks->count() }}</strong> instrumen pilihan investasi</span>
            <div class="flex items-center gap-1 font-mono text-[11px] overflow-x-auto pb-1 sm:pb-0">
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'all']) }}" class="pill text-[11px] py-0.5 px-2 {{ $category === 'all' ? 'pill-active' : 'pill-inactive' }}">Semua</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'idx']) }}" class="pill text-[11px] py-0.5 px-2 {{ $category === 'idx' ? 'pill-active' : 'pill-inactive' }}">Saham IDX</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'forex']) }}" class="pill text-[11px] py-0.5 px-2 {{ $category === 'forex' ? 'pill-active' : 'pill-inactive' }}">Forex</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'commodity']) }}" class="pill text-[11px] py-0.5 px-2 {{ $category === 'commodity' ? 'pill-active' : 'pill-inactive' }}">Komoditas</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'us_stock']) }}" class="pill text-[11px] py-0.5 px-2 {{ $category === 'us_stock' ? 'pill-active' : 'pill-inactive' }}">US Stocks</a>
                <a href="{{ route('screener.index', ['preset' => $preset, 'category' => 'crypto']) }}" class="pill text-[11px] py-0.5 px-2 {{ $category === 'crypto' ? 'pill-active' : 'pill-inactive' }}">Crypto</a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-panel text-muted uppercase text-[10px] border-b border-theme">
                    <tr>
                        <th class="py-2 px-3">Instrumen &amp; Emiten</th>
                        <th class="py-2 px-3">Papan / Grup</th>
                        <th class="py-2 px-3 text-right">Harga Terakhir</th>
                        <th class="py-2 px-3 text-right">Perubahan (%)</th>
                        <th class="py-2 px-3 text-center">Bandarmologi / Likuiditas</th>
                        <th class="py-2 px-3 text-center">Sinyal Konfluensi</th>
                        <th class="py-2 px-3 text-right">Skor Konfluensi</th>
                        <th class="py-2 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme/50 tabular-nums">
                    @forelse($stocks as $stock)
                        @php
                            $showRoute = in_array($stock->category, ['forex', 'commodity'], true)
                                ? route('forex.show', $stock->clean_symbol)
                                : route('stocks.show', $stock->clean_symbol);
                        @endphp
                        <tr class="hover:bg-panel transition-colors">
                            <td class="py-2 px-3 font-sans">
                                <div class="flex items-center gap-1.5">
                                    <button 
                                        type="button"
                                        @click.stop="$store.watchlist.toggle('{{ $stock->clean_symbol }}')"
                                        :aria-label="$store.watchlist.has('{{ $stock->clean_symbol }}') ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                        :title="$store.watchlist.has('{{ $stock->clean_symbol }}') ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                        class="min-w-[32px] min-h-[32px] w-8 h-8 flex items-center justify-center p-1 rounded hover:bg-theme/40 text-muted transition-colors flex-shrink-0"
                                    >
                                        <svg class="w-4 h-4 transition-colors"
                                             :class="$store.watchlist.has('{{ $stock->clean_symbol }}') ? 'text-amber-400 fill-amber-400' : 'text-muted fill-none hover:text-main'"
                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" 
                                                  d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                                        </svg>
                                    </button>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <a href="{{ $showRoute }}" class="font-bold text-main hover:text-brand font-mono">
                                                {{ $stock->clean_symbol }}
                                            </a>
                                            @if($stock->category === 'idx')
                                                <span class="text-[9px] px-1 py-0.2 rounded bg-blue-500/10 text-blue-400 border border-blue-500/20 font-mono">IDX</span>
                                            @elseif($stock->category === 'forex')
                                                <span class="text-[9px] px-1 py-0.2 rounded bg-purple-500/10 text-purple-400 border border-purple-500/20 font-mono">FX</span>
                                            @elseif($stock->category === 'commodity')
                                                <span class="text-[9px] px-1 py-0.2 rounded bg-amber-500/10 text-amber-400 border border-amber-500/20 font-mono">LOGAM</span>
                                            @elseif($stock->category === 'us_stock')
                                                <span class="text-[9px] px-1 py-0.2 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono">US</span>
                                            @elseif($stock->category === 'crypto')
                                                <span class="text-[9px] px-1 py-0.2 rounded bg-orange-500/10 text-orange-400 border border-orange-500/20 font-mono">CRYPTO</span>
                                            @endif
                                        </div>
                                        <div class="text-[10px] text-muted truncate max-w-[200px]">{{ $stock->name }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2 px-3 text-muted text-[11px] font-sans">
                                {{ $stock->board ?: ($stock->currency_group ?: ucfirst($stock->category)) }}
                            </td>
                            <td class="py-2 px-3 text-right">
                                <div class="font-semibold text-main tabular-nums">
                                    {{ $stock->formatted_price }}
                                </div>
                                <div class="text-[9px] text-muted tabular-nums">
                                    @if($stock->data_source === 'delayed')
                                        <span class="text-amber-400/80">Tertunda ~15 mnt</span>
                                    @elseif($stock->data_source === 'verified')
                                        <span class="text-emerald-400/80">Terverifikasi</span>
                                    @elseif($stock->data_source === 'estimate')
                                        <span class="text-blue-400/80">Estimasi</span>
                                    @else
                                        <span class="text-zinc-400/80">Simulasi</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2 px-3 text-right font-semibold tabular-nums {{ $stock->change_percent >= 0 ? 'text-up' : 'text-down' }}">
                                {{ $stock->change_percent >= 0 ? '+' : '' }}{{ number_format($stock->change_percent, 2) }}%
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($stock->category === 'idx')
                                    @if($stock->foreign_net_flow > 10000000000)
                                        <span class="text-up font-semibold text-[11px]">&bull; Akumulasi Masif</span>
                                    @elseif($stock->foreign_net_flow > 0)
                                        <span class="text-up font-semibold text-[11px]">&bull; Akumulasi</span>
                                    @elseif($stock->foreign_net_flow < -10000000000)
                                        <span class="text-down font-semibold text-[11px]">&bull; Distribusi Masif</span>
                                    @elseif($stock->foreign_net_flow < 0)
                                        <span class="text-down font-semibold text-[11px]">&bull; Distribusi</span>
                                    @else
                                        <span class="text-muted text-[11px]">&bull; Netral</span>
                                    @endif
                                @else
                                    <span class="text-emerald-400 font-semibold text-[11px]">&bull; Likuiditas Tinggi</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($stock->latestSignal)
                                    @php
                                        $sig = $stock->latestSignal->signal_type;
                                        $label = match($sig) {
                                            'STRONG BUY' => 'BELI KUAT',
                                            'BUY' => 'BELI',
                                            'NEUTRAL' => 'PANTAU',
                                            'AVOID' => 'HINDARI',
                                            'SELL' => 'JUAL',
                                            default => $sig,
                                        };
                                        $cls = match($sig) {
                                            'STRONG BUY' => 'text-up bg-up/10 border border-up/20',
                                            'BUY' => 'text-emerald-400 bg-emerald-500/10 border border-emerald-500/20',
                                            'NEUTRAL' => 'text-muted bg-panel border border-theme',
                                            'AVOID', 'SELL' => 'text-rose-400 bg-rose-500/10 border border-rose-500/20',
                                            default => 'text-muted bg-panel border border-theme',
                                        };
                                    @endphp
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $cls }}">
                                        {{ $label }}
                                    </span>
                                @else
                                    <span class="text-muted text-[11px]">-</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-right font-semibold text-up tabular-nums" title="Skor gabungan indikator, bukan probabilitas profit">
                                {{ $stock->accuracy_rating ?: ($stock->latestSignal->confidence_score ?? 70) }}/100
                            </td>
                            <td class="py-2 px-3 text-right font-sans">
                                <a href="{{ $showRoute }}" class="btn btn-secondary text-[11px] py-0.5 px-2">
                                    Analisa &rarr;
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-xs text-muted">
                                Tidak ada instrumen yang memenuhi kriteria investasi saat ini. Silakan pilih preset atau kategori lain.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Investment Disclaimer Notice -->
    <div class="p-2.5 bg-surface border border-theme rounded text-[11px] text-muted flex flex-wrap items-center justify-between gap-2">
        <span>Bukan rekomendasi investasi. Seluruh keputusan trading dan investasi merupakan tanggung jawab pribadi.</span>
        <span class="font-mono text-[10px] text-muted/80">Data bersumber dari BEI &amp; Yahoo Finance (~15 mnt delayed)</span>
    </div>

</div>
@endsection
