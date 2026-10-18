<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'SahamVision Pro — Platform Analisa Saham & Trading Presisi Tinggi')</title>

    <!-- Tailwind CSS (CDN) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        brand: '#2962FF',
                        'brand-hover': '#1E53E5',
                        up: '#089981',
                        down: '#F23645',
                        neutral: '#787B86',
                    }
                }
            }
        }
    </script>

    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <!-- TradingView Lightweight Charts (Official Open Source Canvas Charting) -->
    <script src="https://unpkg.com/lightweight-charts@4.2.1/dist/lightweight-charts.standalone.production.js"></script>

    <!-- TradingView Widget Script -->
    <script type="text/javascript" src="https://s3.tradingview.com/tv.js"></script>

    <!-- Font: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg-main: #FFFFFF;
            --bg-surface: #F8F9FD;
            --bg-panel: #F0F3FA;
            --border-color: #E0E3EB;
            --text-primary: #131722;
            --text-secondary: #787B86;
            --accent: #2962FF;
            --accent-hover: #1E53E5;
            --market-up: #089981;
            --market-down: #F23645;
            --market-neutral: #787B86;
            --shadow-hover-primary: 0 4px 14px -1px rgba(41, 98, 255, 0.35);
            --shadow-hover-secondary: 0 4px 12px -2px rgba(0, 0, 0, 0.08);
            --shadow-hover-danger: 0 4px 14px -1px rgba(242, 54, 69, 0.35);
        }

        .dark {
            --bg-main: #131722;
            --bg-surface: #1E222D;
            --bg-panel: #171B26;
            --border-color: #2A2E39;
            --text-primary: #D1D4DC;
            --text-secondary: #787B86;
            --accent: #2962FF;
            --accent-hover: #1E53E5;
            --market-up: #089981;
            --market-down: #F23645;
            --market-neutral: #787B86;
            --shadow-hover-primary: 0 4px 16px -1px rgba(41, 98, 255, 0.5);
            --shadow-hover-secondary: 0 4px 14px -2px rgba(0, 0, 0, 0.45);
            --shadow-hover-danger: 0 4px 16px -1px rgba(242, 54, 69, 0.45);
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: var(--bg-main);
            color: var(--text-primary);
            font-size: 13.5px;
            line-height: 1.4;
        }

        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 4px;
            height: 4px;
        }
        ::-webkit-scrollbar-track {
            background: var(--bg-main);
        }
        ::-webkit-scrollbar-thumb {
            background: var(--border-color);
            border-radius: 2px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: var(--text-secondary);
        }
        [x-cloak] { display: none !important; }

        .bg-main { background-color: var(--bg-main); }
        .bg-surface { background-color: var(--bg-surface); }
        .bg-panel { background-color: var(--bg-panel); }
        .border-theme { border-color: var(--border-color); }
        .text-main { color: var(--text-primary); }
        .text-muted { color: var(--text-secondary); }
        .text-up { color: var(--market-up); }
        .text-down { color: var(--market-down); }
        .text-accent { color: var(--accent); }
        .bg-accent { background-color: var(--accent); }

        /* Component: Buttons & Pills */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.375rem;
            padding: 0.375rem 0.75rem;
            font-size: 0.8125rem;
            font-weight: 500;
            line-height: 1.25;
            border-radius: 0.375rem;
            border: 1px solid transparent;
            cursor: pointer;
            user-select: none;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 150ms cubic-bezier(0.4, 0, 0.2, 1), filter 150ms ease, box-shadow 150ms cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* UI 2: Button shadow hover/active styling (.btn-lift, soft glow on dark mode) */
        .btn-lift {
            transition: transform 150ms cubic-bezier(0.4, 0, 0.2, 1), box-shadow 150ms cubic-bezier(0.4, 0, 0.2, 1), filter 150ms ease;
            will-change: transform, box-shadow;
        }
        @media (hover: hover) {
            .btn:hover:not(:disabled),
            .btn-lift:hover:not(:disabled) {
                transform: translateY(-1.5px);
                box-shadow: 0 6px 18px -2px rgba(41, 98, 255, 0.35);
            }
            .dark .btn:hover:not(:disabled),
            .dark .btn-lift:hover:not(:disabled) {
                transform: translateY(-1.5px);
                box-shadow: 0 6px 20px -2px rgba(41, 98, 255, 0.55), 0 0 14px 2px rgba(41, 98, 255, 0.25);
            }
        }
        .btn:active:not(:disabled),
        .btn-lift:active:not(:disabled) {
            transform: translateY(0.5px) scale(0.98);
            box-shadow: 0 2px 6px -1px rgba(0, 0, 0, 0.2);
        }

        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        .btn:focus-visible {
            outline: none;
            box-shadow: 0 0 0 2px var(--bg-main), 0 0 0 4px var(--accent);
        }

        .btn:disabled,
        .btn[disabled] {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        .btn.loading {
            position: relative;
            pointer-events: none;
            color: transparent !important;
        }

        .btn.loading::after {
            content: '';
            position: absolute;
            width: 1rem;
            height: 1rem;
            top: calc(50% - 0.5rem);
            left: calc(50% - 0.5rem);
            border: 2px solid currentColor;
            border-right-color: transparent;
            border-radius: 50%;
            animation: btn-spin 0.6s linear infinite;
        }

        @keyframes btn-spin {
            to { transform: rotate(360deg); }
        }

        .btn-primary {
            background-color: var(--accent);
            color: #FFFFFF;
            border-color: var(--accent);
        }
        @media (hover: hover) {
            .btn-primary:hover:not(:disabled) {
                background-color: var(--accent-hover);
                border-color: var(--accent-hover);
                box-shadow: var(--shadow-hover-primary);
            }
        }
        .btn-primary:active:not(:disabled) {
            filter: brightness(0.92);
        }

        .btn-secondary {
            background-color: var(--bg-panel);
            color: var(--text-primary);
            border-color: var(--border-color);
        }
        @media (hover: hover) {
            .btn-secondary:hover:not(:disabled) {
                filter: brightness(1.08);
                border-color: var(--text-secondary);
                box-shadow: var(--shadow-hover-secondary);
            }
            .dark .btn-secondary:hover:not(:disabled) {
                filter: brightness(1.15);
                border-color: var(--text-secondary);
                box-shadow: var(--shadow-hover-secondary);
            }
        }
        .btn-secondary:active:not(:disabled) {
            filter: brightness(0.92);
        }

        .btn-danger {
            background-color: var(--market-down);
            color: #FFFFFF;
            border-color: var(--market-down);
        }
        @media (hover: hover) {
            .btn-danger:hover:not(:disabled) {
                filter: brightness(1.08);
                box-shadow: var(--shadow-hover-danger);
            }
        }
        .btn-danger:active:not(:disabled) {
            filter: brightness(0.92);
        }

        .btn-ghost {
            background-color: transparent;
            color: var(--text-secondary);
            border-color: transparent;
        }
        @media (hover: hover) {
            .btn-ghost:hover:not(:disabled) {
                color: var(--text-primary);
                background-color: var(--bg-panel);
                box-shadow: var(--shadow-hover-secondary);
            }
        }
        .btn-ghost:active:not(:disabled) {
            filter: brightness(0.92);
        }

        .btn-icon {
            padding: 0.375rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 0.375rem;
            background-color: transparent;
            color: var(--text-secondary);
            border: 1px solid transparent;
            cursor: pointer;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 150ms ease, filter 150ms ease, box-shadow 150ms ease;
        }
        @media (hover: hover) {
            .btn-icon:hover:not(:disabled) {
                color: var(--text-primary);
                background-color: var(--bg-panel);
                box-shadow: var(--shadow-hover-secondary);
            }
        }
        .btn-icon:active:not(:disabled) {
            transform: scale(0.98);
        }
        .btn-icon:focus-visible {
            outline: none;
            box-shadow: 0 0 0 2px var(--bg-main), 0 0 0 4px var(--accent);
        }
        .btn-icon:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        .pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.25rem;
            padding: 0.2rem 0.55rem;
            font-size: 0.6875rem;
            font-weight: 500;
            line-height: 1.2;
            border-radius: 9999px;
            border: 1px solid var(--border-color);
            background-color: var(--bg-panel);
            color: var(--text-secondary);
            cursor: pointer;
            user-select: none;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 150ms ease, filter 150ms ease, box-shadow 150ms ease;
        }
        @media (hover: hover) {
            .pill:hover:not(:disabled) {
                color: var(--text-primary);
                border-color: var(--text-secondary);
                filter: brightness(1.08);
                box-shadow: var(--shadow-hover-secondary);
            }
        }
        .pill:active:not(:disabled) {
            transform: scale(0.98);
            filter: brightness(0.92);
        }
        .pill:focus-visible {
            outline: none;
            box-shadow: 0 0 0 2px var(--bg-main), 0 0 0 3px var(--accent);
        }
        .pill.active,
        .pill-active {
            background-color: var(--accent);
            color: #FFFFFF;
            border-color: var(--accent);
        }
        @media (hover: hover) {
            .pill.active:hover:not(:disabled),
            .pill-active:hover:not(:disabled) {
                background-color: var(--accent-hover);
                border-color: var(--accent-hover);
                box-shadow: var(--shadow-hover-primary);
            }
        }
        .pill-inactive {
            background-color: var(--bg-panel);
            color: var(--text-secondary);
            border-color: var(--border-color);
        }

        @media (prefers-reduced-motion: reduce) {
            .btn, .btn-icon, .pill {
                transition: none !important;
                transform: none !important;
            }
        }

        /* Ganti semua font-mono menjadi Inter dengan tabular-nums */
        .font-mono {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
            font-variant-numeric: tabular-nums;
        }
    </style>

    <script>
        // Initialize Theme from localStorage or default to Dark
        if (localStorage.theme === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }

        // Global Alpine Watchlist Store (sv_watchlist)
        document.addEventListener('alpine:init', () => {
            const STORAGE_KEY = 'sv_watchlist';
            const DEFAULT_SYMBOLS = ['BBCA', 'BBRI', 'BMRI', 'BBNI', 'ASII', 'TLKM', 'GOTO'];

            function cleanSymbol(sym) {
                if (!sym) return '';
                return String(sym).replace(/\.JK$/i, '').toUpperCase().trim();
            }

            function readStorage() {
                try {
                    const raw = localStorage.getItem(STORAGE_KEY);
                    if (raw === null) {
                        localStorage.setItem(STORAGE_KEY, JSON.stringify(DEFAULT_SYMBOLS));
                        return [...DEFAULT_SYMBOLS];
                    }
                    const parsed = JSON.parse(raw);
                    if (Array.isArray(parsed)) {
                        return parsed.map(cleanSymbol).filter(Boolean).slice(0, 100);
                    }
                } catch (e) {
                    console.warn('Gagal membaca sv_watchlist dari localStorage', e);
                }
                return [...DEFAULT_SYMBOLS];
            }

            function writeStorage(items) {
                try {
                    localStorage.setItem(STORAGE_KEY, JSON.stringify(items.slice(0, 100)));
                } catch (e) {
                    console.warn('Gagal menyimpan sv_watchlist ke localStorage', e);
                }
            }

            Alpine.store('watchlist', {
                items: readStorage(),
                toastMessage: '',
                toastTimeout: null,

                showToast(msg) {
                    this.toastMessage = msg;
                    if (this.toastTimeout) clearTimeout(this.toastTimeout);
                    this.toastTimeout = setTimeout(() => {
                        this.toastMessage = '';
                    }, 2000);
                },

                has(symbol) {
                    const clean = cleanSymbol(symbol);
                    return this.items.includes(clean);
                },

                toggle(symbol) {
                    const clean = cleanSymbol(symbol);
                    if (!clean) return;
                    if (this.has(clean)) {
                        this.remove(clean);
                    } else {
                        if (this.items.length >= 100) {
                            this.showToast('Maksimal 100 saham di watchlist');
                            return;
                        }
                        this.items = [...this.items, clean];
                        writeStorage(this.items);
                        this.showToast('Ditambahkan ke watchlist');
                        window.dispatchEvent(new CustomEvent('watchlist-changed', { detail: { items: this.items } }));
                    }
                },

                remove(symbol) {
                    const clean = cleanSymbol(symbol);
                    if (!clean) return;
                    this.items = this.items.filter(s => s !== clean);
                    writeStorage(this.items);
                    this.showToast('Dihapus dari watchlist');
                    window.dispatchEvent(new CustomEvent('watchlist-changed', { detail: { items: this.items } }));
                },

                syncFromStorage() {
                    this.items = readStorage();
                    window.dispatchEvent(new CustomEvent('watchlist-changed', { detail: { items: this.items } }));
                }
            });

            window.addEventListener('storage', (event) => {
                if (event.key === STORAGE_KEY) {
                    Alpine.store('watchlist').syncFromStorage();
                }
            });
        });
    </script>
</head>
<body class="min-h-screen flex flex-col bg-main text-main antialiased selection:bg-brand selection:text-white" x-data="themeManager()">

    <!-- Pinned Top Header Container (Ticker Bar + Navbar) -->
    <div class="sticky top-0 z-40 bg-surface/95 backdrop-blur-md border-b border-theme shadow-sm">
        <!-- Ticker Bar Atas: data dari config/market.php -->
        <div class="bg-panel border-b border-theme px-3 py-1 text-xs flex items-center justify-between overflow-x-auto whitespace-nowrap">
            <div class="flex items-center gap-3 text-[11px]">
                <div class="flex items-center gap-1.5 font-semibold {{ $marketOpen ? 'text-up' : 'text-muted' }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $marketOpen ? 'bg-up' : 'bg-muted' }}"></span>
                    <span class="tracking-wide uppercase text-[10px]">
                        @if($marketOpen)
                            SESI BERLANGSUNG
                        @else
                            PENUTUPAN 16 OKT 2026 - PASAR TUTUP
                        @endif
                    </span>
                </div>
                <span class="text-muted">|</span>
                <span class="text-muted tabular-nums">{{ $marketAsOf }}</span>
                <span class="text-muted">|</span>
                <div class="flex items-center gap-4 text-[11px] tabular-nums">
                    @foreach($marketTicker as $t)
                        @php
                            $cls = $t['pct'] > 0 ? 'text-up' : ($t['pct'] < 0 ? 'text-down' : 'text-muted');
                            $sign = $t['pct'] > 0 ? '+' : '';
                            $pctFmt = $t['pct'] != 0 ? " ({$sign}" . number_format($t['pct'], 2) . '%' . ")" : '';
                        @endphp
                        <span>{{ $t['label'] }}: <strong class="{{ $cls }}">{{ $t['price'] }}{{ $pctFmt }}</strong>@if(!$t['verified'])<span class="text-[9px] text-muted ml-0.5">*</span>@endif</span>
                    @endforeach
                </div>
            </div>

            <div class="hidden md:flex items-center gap-2 text-[11px] text-muted tabular-nums">
                <span>Asing: <strong class="{{ $ihsg['foreign_flow_value'] >= 0 ? 'text-up' : 'text-down' }}">{{ $ihsg['foreign_flow_display'] }}</strong></span>
                <span class="text-muted">|</span>
                <span class="text-[10px] text-muted italic">Simulasi &mdash; bukan rekomendasi investasi</span>
            </div>
        </div>

        <!-- Thin Top Navbar (Stockbit & TradingView Style) -->
        <header class="bg-transparent">
            <div class="max-w-[1560px] mx-auto px-3 sm:px-4 h-12 flex items-center justify-between">
            
            <!-- Left: Logo, Market Switcher & Search Box with Suggestions -->
            <div class="flex items-center gap-4 sm:gap-6">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
                    <div class="h-6 w-6 rounded bg-brand flex items-center justify-center">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                        </svg>
                    </div>
                    <span class="font-semibold text-sm text-main tracking-tight">SahamVision</span>
                </a>

                <!-- Pengalih Saham | Forex -->
                <div class="inline-flex p-0.5 rounded-full bg-panel border border-theme text-xs">
                    <a href="{{ route('stocks.show', 'BBCA.JK') }}" class="pill {{ !request()->routeIs('forex.*') ? 'active' : '' }}">Saham</a>
                    <a href="{{ route('forex.index') }}" class="pill {{ request()->routeIs('forex.*') ? 'active' : '' }}">Forex</a>
                </div>

                <!-- Kotak Pencarian Emiten dengan Auto-Saran -->
                <div class="relative" x-data="{
                    open: false,
                    query: '',
                    results: [],
                    loading: false,
                    activeIdx: -1,
                    searchTimer: null,
                    doSearch() {
                        clearTimeout(this.searchTimer);
                        if (!this.query || this.query.trim().length < 1) {
                            this.results = [];
                            this.activeIdx = -1;
                            return;
                        }
                        this.searchTimer = setTimeout(async () => {
                            this.loading = true;
                            try {
                                const res = await fetch('/api/v1/search?q=' + encodeURIComponent(this.query.trim()));
                                const json = await res.json();
                                this.results = json.data || [];
                                this.activeIdx = -1;
                            } catch (e) {
                                this.results = [];
                            } finally {
                                this.loading = false;
                            }
                        }, 150);
                    },
                    moveDown() {
                        if (this.results.length === 0) return;
                        this.activeIdx = (this.activeIdx + 1) % this.results.length;
                    },
                    moveUp() {
                        if (this.results.length === 0) return;
                        this.activeIdx = (this.activeIdx - 1 + this.results.length) % this.results.length;
                    },
                    selectActive() {
                        if (this.activeIdx >= 0 && this.results[this.activeIdx]) {
                            const it = this.results[this.activeIdx];
                            if (it.category === 'forex' || it.category === 'commodity') {
                                window.location.href = '/forex/' + it.symbol;
                            } else {
                                window.location.href = '/stocks/' + it.full_symbol;
                            }
                        }
                    }
                }"
                @keydown.window.prevent.slash="$refs.searchInput.focus(); open = true;"
                >
                    <div class="relative">
                        <input
                            type="text"
                            x-ref="searchInput"
                            x-model="query"
                            @input="doSearch()"
                            @focus="open = true; if(query.length >= 1) doSearch();"
                            @click.away="open = false"
                            @keydown.escape="open = false; $refs.searchInput.blur();"
                            @keydown.arrow-down.prevent="moveDown()"
                            @keydown.arrow-up.prevent="moveUp()"
                            @keydown.enter.prevent="selectActive()"
                            placeholder="Cari emiten BEI / pair forex (EUR/USD, XAU)... (/)"
                            class="w-48 sm:w-72 bg-panel border border-theme rounded px-2.5 py-1 text-xs text-main placeholder-muted focus:outline-none focus:border-brand tabular-nums transition-all"
                        >
                        <svg class="w-3.5 h-3.5 text-muted absolute right-2.5 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <!-- Instant Search Dropdown Suggestions -->
                    <div 
                        x-show="open" 
                        x-cloak 
                        class="absolute left-0 mt-1 w-80 max-h-80 overflow-y-auto bg-surface border border-theme rounded shadow-xl py-1 text-xs z-50 divide-y divide-theme"
                    >
                        <template x-if="query.trim().length >= 1">
                            <div>
                                <div class="px-2.5 py-1 text-[10px] text-muted uppercase font-semibold flex items-center justify-between">
                                    <span>Hasil Pencarian</span>
                                    <span x-show="loading" class="text-brand animate-pulse">Memuat...</span>
                                </div>
                                <template x-for="(item, idx) in results" :key="item.full_symbol">
                                    <div :class="activeIdx === idx ? 'bg-panel' : ''"
                                         class="flex items-center justify-between px-2.5 py-1.5 hover:bg-panel transition-colors group">
                                        <div class="flex items-center gap-1.5 flex-1 min-w-0">
                                            <button 
                                                type="button"
                                                @click.stop="$store.watchlist.toggle(item.symbol)"
                                                :aria-label="$store.watchlist.has(item.symbol) ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                                :title="$store.watchlist.has(item.symbol) ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                                class="min-w-[32px] min-h-[32px] w-8 h-8 flex items-center justify-center p-1 rounded hover:bg-theme/40 text-muted transition-colors flex-shrink-0"
                                            >
                                                <svg class="w-4 h-4 transition-colors"
                                                     :class="$store.watchlist.has(item.symbol) ? 'text-amber-400 fill-amber-400' : 'text-muted fill-none hover:text-main'"
                                                     viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                    <path stroke-linecap="round" stroke-linejoin="round" 
                                                          d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                                                </svg>
                                            </button>
                                            <a :href="(item.category === 'forex' || item.category === 'commodity') ? '/forex/' + item.symbol : '/stocks/' + item.full_symbol"
                                               class="flex-1 min-w-0">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-semibold text-main" x-text="item.provider_symbol || item.symbol"></span>
                                                    <span class="pill text-[9px]" :class="item.type_badge === 'Forex' ? 'bg-amber-500/10 text-amber-500 border-amber-500/30' : 'bg-brand/10 text-brand border-brand/30'" x-text="item.type_badge || 'Saham'"></span>
                                                    <span x-show="item.board" class="pill text-[9px]" x-text="item.board"></span>
                                                    <span x-show="item.data_source === 'estimate'" class="pill text-[9px] text-brand border-brand">Est</span>
                                                    <span x-show="item.data_source === 'simulated'" class="pill text-[9px] text-muted">Sim</span>
                                                </div>
                                                <div class="text-muted text-[11px] truncate max-w-[150px]" x-text="item.name"></div>
                                            </a>
                                        </div>
                                        <a :href="(item.category === 'forex' || item.category === 'commodity') ? '/forex/' + item.symbol : '/stocks/' + item.full_symbol"
                                           class="text-right tabular-nums pl-2">
                                            <div class="font-semibold text-main" x-text="item.formatted_price"></div>
                                            <div class="text-[10px] font-semibold" :class="item.change_percent >= 0 ? 'text-up' : 'text-down'">
                                                <span x-text="(item.change_percent >= 0 ? '+' : '') + item.change_percent + '%'"></span>
                                            </div>
                                        </a>
                                    </div>
                                </template>
                                <div x-show="!loading && results.length === 0" class="px-2.5 py-3 text-center text-muted text-[11px]">
                                    Kode atau nama emiten tidak ditemukan
                                </div>
                            </div>
                        </template>

                        <template x-if="query.trim().length === 0">
                            <div>
                                <div class="px-2.5 py-1 text-[10px] text-muted uppercase font-semibold">Emiten Populer</div>
                                @php
                                    $popularSymbols = ['BBCA', 'BBRI', 'BMRI', 'ASII', 'TLKM'];
                                    $popularList = \App\Models\Stock::where('is_active', true)
                                        ->whereIn('symbol', array_map(fn($s) => $s . '.JK', $popularSymbols))
                                        ->get();
                                @endphp
                                @foreach($popularList as $pop)
                                    @php
                                        $cleanSym = preg_replace('/\.JK$/i', '', $pop->symbol);
                                        $priceDisp = $pop->last_price > 0 ? number_format($pop->last_price, 0, ',', '.') : 'Pantau';
                                    @endphp
                                    <div class="flex items-center justify-between px-2.5 py-1.5 hover:bg-panel transition-colors group">
                                        <div class="flex items-center gap-1.5 flex-1 min-w-0">
                                            <button 
                                                type="button"
                                                @click.stop="$store.watchlist.toggle('{{ $cleanSym }}')"
                                                :aria-label="$store.watchlist.has('{{ $cleanSym }}') ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                                :title="$store.watchlist.has('{{ $cleanSym }}') ? 'Hapus dari watchlist' : 'Tambah ke watchlist'"
                                                class="min-w-[32px] min-h-[32px] w-8 h-8 flex items-center justify-center p-1 rounded hover:bg-theme/40 text-muted transition-colors flex-shrink-0"
                                            >
                                                <svg class="w-4 h-4 transition-colors"
                                                     :class="$store.watchlist.has('{{ $cleanSym }}') ? 'text-amber-400 fill-amber-400' : 'text-muted fill-none hover:text-main'"
                                                     viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                    <path stroke-linecap="round" stroke-linejoin="round" 
                                                          d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                                                </svg>
                                            </button>
                                            <a href="{{ route('stocks.show', $pop->symbol) }}" class="flex-1 min-w-0">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-semibold text-main">{{ $cleanSym }}</span>
                                                    <span class="pill text-[9px]">Saham</span>
                                                </div>
                                                <span class="text-muted text-[11px] truncate block">{{ $pop->name }}</span>
                                            </a>
                                        </div>
                                        <a href="{{ route('stocks.show', $pop->symbol) }}" class="text-main tabular-nums font-semibold pl-2">
                                            {{ $priceDisp }}
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Main Menu Links -->
                <nav class="hidden lg:flex items-center gap-1 text-xs">
                    <a href="{{ route('dashboard') }}" class="px-2.5 py-1 rounded font-medium transition-colors {{ request()->routeIs('dashboard') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        Dashboard
                    </a>
                    <a href="{{ route('stocks.show', 'BBCA.JK') }}" class="px-2.5 py-1 rounded font-medium transition-colors {{ request()->routeIs('stocks.*') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        Grafik &amp; Analisa
                    </a>
                    <a href="{{ route('signals.index') }}" class="px-2.5 py-1 rounded font-medium transition-colors flex items-center gap-1.5 {{ request()->routeIs('signals.*') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        <span>Sinyal Akurat</span>
                        <span class="h-1.5 w-1.5 rounded-full bg-up"></span>
                    </a>
                    <a href="{{ route('screener.index') }}" class="px-2.5 py-1 rounded font-medium transition-colors {{ request()->routeIs('screener.*') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        Screener
                    </a>
                    <a href="{{ route('portfolio.index') }}" class="px-2.5 py-1 rounded font-medium transition-colors {{ request()->routeIs('portfolio.*') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        Portofolio
                    </a>
                    <a href="{{ route('paper-trading.index') }}" class="px-2.5 py-1 rounded font-medium transition-colors {{ request()->routeIs('paper-trading.*') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        Paper Trading
                    </a>
                    <a href="{{ route('backtest.index') }}" class="px-2.5 py-1 rounded font-medium transition-colors {{ request()->routeIs('backtest.*') ? 'bg-panel text-main font-semibold border-b-2 border-brand' : 'text-muted hover:text-main' }}">
                        Backtester
                    </a>
                </nav>
            </div>

            <!-- Right: Theme Switcher & User Profile Icon -->
            <div class="flex items-center gap-2">
                <!-- Theme Toggle Button (Dark / Light) -->
                <button 
                    @click="toggleTheme()" 
                    class="btn-icon border border-theme"
                    title="Ganti Tema (Gelap / Terang)"
                >
                    <!-- Sun icon when dark -->
                    <template x-if="isDark">
                        <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                    </template>
                    <!-- Moon icon when light -->
                    <template x-if="!isDark">
                        <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                        </svg>
                    </template>
                </button>

                <!-- Simulasi Order CTA Button -->
                <a href="{{ route('paper-trading.index') }}" class="btn btn-primary text-xs">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span class="hidden sm:inline">Order Virtual</span>
                </a>

                <!-- User Profile Avatar -->
                <div class="h-6 w-6 rounded-full bg-panel border border-theme flex items-center justify-center text-[10px] font-semibold text-main cursor-pointer" title="Akun Pengguna">
                    TR
                </div>
            </div>
        </div>
    </header>

    <!-- Mobile Horizontal Scrollable Top Navigation (UI 1: snap-x, always pinned at top) -->
    <nav class="lg:hidden border-t border-theme/60 bg-surface/95 px-3 py-1.5 flex items-center gap-1.5 overflow-x-auto snap-x no-scrollbar text-xs">
        <a href="{{ route('dashboard') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all {{ request()->routeIs('dashboard') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            Dashboard
        </a>
        <a href="{{ route('stocks.show', 'BBCA.JK') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all {{ request()->routeIs('stocks.*') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            Grafik &amp; Analisa
        </a>
        <a href="{{ route('signals.index') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all inline-flex items-center gap-1.5 {{ request()->routeIs('signals.*') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            <span>Sinyal</span>
            <span class="h-1.5 w-1.5 rounded-full bg-up animate-pulse"></span>
        </a>
        <a href="{{ route('screener.index') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all {{ request()->routeIs('screener.*') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            Screener
        </a>
        <a href="{{ route('portfolio.index') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all {{ request()->routeIs('portfolio.*') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            Portofolio
        </a>
        <a href="{{ route('paper-trading.index') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all {{ request()->routeIs('paper-trading.*') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            Paper Trading
        </a>
        <a href="{{ route('backtest.index') }}" class="snap-start shrink-0 px-3 py-1 rounded font-medium transition-all {{ request()->routeIs('backtest.*') ? 'bg-brand text-white font-semibold shadow-sm' : 'bg-panel text-muted hover:text-main' }}">
            Backtester
        </a>
    </nav>
    </div>

    <!-- Global Feedback Alert Toasts -->
    @if(session('success'))
        <div class="max-w-[1560px] mx-auto px-3 mt-2 w-full">
            <div class="bg-surface border border-up text-up px-3 py-1.5 rounded text-xs flex items-center justify-between">
                <span>&check; {{ session('success') }}</span>
                <button onclick="this.parentElement.remove()" class="text-muted hover:text-main">&times;</button>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="max-w-[1560px] mx-auto px-3 mt-2 w-full">
            <div class="bg-surface border border-down text-down px-3 py-1.5 rounded text-xs flex items-center justify-between">
                <span>&times; {{ session('error') }}</span>
                <button onclick="this.parentElement.remove()" class="text-muted hover:text-main">&times;</button>
            </div>
        </div>
    @endif

    <!-- Main Content Body -->
    <main class="flex-1 max-w-[1560px] mx-auto px-2 sm:px-3 py-3 w-full">
        @yield('content')
    </main>

    <!-- Bottom Footer -->
    <footer class="mt-auto border-t border-theme bg-surface py-2 text-[11px] text-muted">
        <div class="max-w-[1560px] mx-auto px-3 flex flex-col sm:flex-row items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="font-semibold text-main">SahamVision Pro</span>
                <span>&bull;</span>
                <span>Gaya Stockbit &amp; TradingView</span>
                <span>&bull;</span>
                <span class="text-up font-mono">17 Okt 2026</span>
            </div>
            <div>
                Data diperbarui secara berkala dengan kalkulasi konfluensi teknikal teruji.
            </div>
        </div>
    </footer>

    <!-- Global Watchlist Toast Notification (2s) -->
    <div 
        x-data
        x-show="$store.watchlist && $store.watchlist.toastMessage"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-2"
        x-cloak
        class="fixed bottom-14 right-4 z-50 bg-surface border border-theme shadow-2xl rounded-md px-3 py-2 text-xs font-semibold text-main flex items-center gap-2 pointer-events-none"
    >
        <svg class="w-4 h-4 text-amber-400 fill-amber-400 flex-shrink-0" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
        </svg>
        <span x-text="$store.watchlist ? $store.watchlist.toastMessage : ''"></span>
    </div>

    @stack('scripts')

    <script>
        function themeManager() {
            return {
                isDark: document.documentElement.classList.contains('dark'),
                toggleTheme() {
                    this.isDark = !this.isDark;
                    if (this.isDark) {
                        document.documentElement.classList.add('dark');
                        localStorage.theme = 'dark';
                    } else {
                        document.documentElement.classList.remove('dark');
                        localStorage.theme = 'light';
                    }
                    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { isDark: this.isDark } }));
                }
            }
        }
    </script>
</body>
</html>
