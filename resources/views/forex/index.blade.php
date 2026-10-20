@extends('layouts.app')

@section('title', 'Pasar Forex & Komoditas | SahamVision Pro')

@section('content')
<div class="space-y-4">

    <!-- Top Banner & Market Status -->
    <div class="bg-surface border border-theme rounded-lg p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-lg font-bold text-main tracking-tight">Pasar Forex &amp; Logam Mulia</h1>
                <span class="pill text-xs {{ $isMarketOpen ? 'bg-up/10 text-up border-up/30' : 'bg-down/10 text-down border-down/30' }}">
                    {{ $isMarketOpen ? '● Pasar Buka' : '● Pasar Forex Tutup' }}
                </span>
            </div>
            <p class="text-xs text-muted mt-1">
                Data pasangan mata uang global dan komoditas logam mulia via Twelve Data API. Sinyal mendukung posisi BUY &amp; SELL (Long/Short).
            </p>
        </div>

        @if(! $isMarketOpen)
            <div class="px-3 py-2 rounded border border-amber-500/30 bg-amber-500/10 text-amber-500 text-xs flex items-center gap-2">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Pasar forex tutup pada akhir pekan (Sabtu-Minggu). Kuotasi menampilkan penutupan sesi.</span>
            </div>
        @endif
    </div>

    <!-- Filters, Search & Tabs -->
    <div class="bg-surface border border-theme rounded-lg p-3 space-y-3">
        <!-- Tabs Group -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-theme pb-2.5">
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('forex.index', array_merge(request()->except('page', 'group'), ['group' => 'all'])) }}"
                   class="pill {{ $group === 'all' ? 'pill-active' : 'pill-inactive' }}">
                    Semua ({{ $counts['all'] }})
                </a>
                <a href="{{ route('forex.index', array_merge(request()->except('page', 'group'), ['group' => 'Major'])) }}"
                   class="pill {{ $group === 'Major' ? 'pill-active' : 'pill-inactive' }}">
                    Major ({{ $counts['Major'] }})
                </a>
                <a href="{{ route('forex.index', array_merge(request()->except('page', 'group'), ['group' => 'Minor'])) }}"
                   class="pill {{ $group === 'Minor' ? 'pill-active' : 'pill-inactive' }}">
                    Minor ({{ $counts['Minor'] }})
                </a>
                <a href="{{ route('forex.index', array_merge(request()->except('page', 'group'), ['group' => 'Exotic'])) }}"
                   class="pill {{ $group === 'Exotic' ? 'pill-active' : 'pill-inactive' }}">
                    Exotic ({{ $counts['Exotic'] }})
                </a>
                <a href="{{ route('forex.index', array_merge(request()->except('page', 'group'), ['group' => 'Exotic-Cross'])) }}"
                   class="pill {{ $group === 'Exotic-Cross' ? 'pill-active' : 'pill-inactive' }}">
                    Exotic Cross ({{ $counts['Exotic-Cross'] }})
                </a>
                <a href="{{ route('forex.index', array_merge(request()->except('page', 'group'), ['group' => 'Metals'])) }}"
                   class="pill {{ $group === 'Metals' ? 'pill-active' : 'pill-inactive' }}">
                    Logam ({{ $counts['Metals'] }})
                </a>
            </div>

            <!-- Action & Indicator -->
            <div class="flex items-center gap-2">
                <a href="{{ route('signals.forex') }}" class="btn btn-secondary text-xs inline-flex items-center gap-1.5 py-1 px-2.5">
                    <span>Sinyal Forex</span>
                    <span class="h-1.5 w-1.5 rounded-full bg-up"></span>
                </a>
                <span class="text-xs text-muted tabular-nums">
                    Menampilkan {{ $pairs->firstItem() ?? 0 }}-{{ $pairs->lastItem() ?? 0 }} dari {{ $pairs->total() }} pair
                </span>
            </div>
        </div>

        <!-- Search & Sorting Bar -->
        <form method="GET" action="{{ route('forex.index') }}" class="flex flex-col sm:flex-row items-center justify-between gap-2">
            <input type="hidden" name="group" value="{{ $group }}">
            
            <div class="relative w-full sm:w-80">
                <input
                    type="text"
                    name="q"
                    value="{{ $q }}"
                    placeholder="Cari pair (e.g. EUR/USD, XAU, JPY)..."
                    class="w-full bg-panel border border-theme rounded px-3 py-1.5 text-xs text-main placeholder-muted focus:outline-none focus:border-brand tabular-nums"
                >
                @if(!empty($q))
                    <a href="{{ route('forex.index', ['group' => $group]) }}" class="absolute right-2.5 top-2 text-muted hover:text-main text-xs">✕</a>
                @endif
            </div>

            <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                <select name="sort" onchange="this.form.submit()" class="bg-panel border border-theme rounded px-2.5 py-1.5 text-xs text-main focus:outline-none focus:border-brand">
                    <option value="group" {{ $sort === 'group' ? 'selected' : '' }}>Urut: Kategori &amp; Simbol</option>
                    <option value="symbol_asc" {{ $sort === 'symbol_asc' ? 'selected' : '' }}>Simbol A-Z</option>
                    <option value="symbol_desc" {{ $sort === 'symbol_desc' ? 'selected' : '' }}>Simbol Z-A</option>
                    <option value="pips_desc" {{ $sort === 'pips_desc' ? 'selected' : '' }}>Perubahan Tertinggi (%)</option>
                    <option value="pips_asc" {{ $sort === 'pips_asc' ? 'selected' : '' }}>Perubahan Terendah (%)</option>
                </select>

                <button type="submit" class="btn btn-primary text-xs px-3 py-1.5">
                    Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Pairs Table -->
    <div class="bg-surface border border-theme rounded-lg overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-panel/75 text-muted uppercase text-[10px] tracking-wider border-b border-theme">
                        <th class="py-2.5 px-3">Instrumen / Pair</th>
                        <th class="py-2.5 px-3">Nama Pair</th>
                        <th class="py-2.5 px-3">Grup</th>
                        <th class="py-2.5 px-3 text-right">Harga Terakhir</th>
                        <th class="py-2.5 px-3 text-right">Perubahan (%)</th>
                        <th class="py-2.5 px-3 text-center">Status Data</th>
                        <th class="py-2.5 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-theme">
                    @forelse($pairs as $p)
                        @php
                            $isJpy = str_contains($p->provider_symbol ?? $p->symbol, 'JPY');
                            $isMetal = str_starts_with($p->symbol, 'XAU') || str_starts_with($p->symbol, 'XAG') || $p->category === 'commodity';
                            $decimals = $isMetal ? 2 : ($isJpy ? 3 : 5);
                            $formattedPrice = $p->current_price > 0 ? number_format($p->current_price, $decimals, '.', ',') : '-';
                            $chgPct = (float) $p->change_percent;
                        @endphp
                        <tr class="hover:bg-panel/50 transition-colors">
                            <td class="py-2.5 px-3">
                                <a href="{{ route('forex.show', $p->symbol) }}" class="flex items-center gap-2 group">
                                    <span class="font-bold text-main group-hover:text-brand transition-colors text-xs">
                                        {{ $p->provider_symbol ?? $p->symbol }}
                                    </span>
                                    <span class="pill text-[9px] {{ $isMetal ? 'bg-amber-500/10 text-amber-500 border-amber-500/30' : 'bg-brand/10 text-brand border-brand/30' }}">
                                        {{ $p->category === 'commodity' ? 'Metals' : 'Forex' }}
                                    </span>
                                </a>
                            </td>
                            <td class="py-2.5 px-3 text-muted truncate max-w-[200px]">
                                {{ $p->name }}
                            </td>
                            <td class="py-2.5 px-3">
                                <span class="pill text-[10px] bg-panel text-muted border-theme">
                                    {{ $p->currency_group ?? 'Minor' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-semibold text-main tabular-nums">
                                {{ $formattedPrice }}
                            </td>
                            <td class="py-2.5 px-3 text-right font-medium tabular-nums {{ $chgPct >= 0 ? 'text-up' : 'text-down' }}">
                                {{ ($chgPct >= 0 ? '+' : '') . number_format($chgPct, 2) }}%
                            </td>
                            <td class="py-2.5 px-3 text-center">
                                @if($p->data_source === 'verified')
                                    <span class="pill text-[10px] bg-emerald-500/10 text-emerald-500 border-emerald-500/30">Terverifikasi</span>
                                @elseif($p->data_source === 'delayed')
                                    <span class="pill text-[10px] bg-sky-500/10 text-sky-500 border-sky-500/30">Tertunda ~15 mnt</span>
                                @elseif($p->data_source === 'estimate')
                                    <span class="pill text-[10px] bg-brand/10 text-brand border-brand/30">Estimasi</span>
                                @else
                                    <span class="pill text-[10px] bg-sky-500/10 text-sky-500 border-sky-500/30">Tertunda</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-right">
                                <a href="{{ route('forex.show', $p->symbol) }}" class="btn btn-secondary text-[11px] px-2.5 py-1">
                                    Analisa
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-muted">
                                Tidak ada pasangan mata uang atau komoditas yang cocok dengan filter pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($pairs->hasPages())
            <div class="p-3 border-t border-theme">
                {{ $pairs->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
