# SahamVision Pro — Progress Tracker

## PROMPT 0 — Tutup sisa Tahap 1

- [x] T0.1 Hapus jalur simulasi (generateCandlesForStock, generateOrderbook, getRunningTrades, SeedOrderBookProvider simulasi, dummyBacktestResult) ✅ commit 5a91837
- [x] T0.2 Buat `php artisan market:purge-simulated` — hapus historical_prices simulasi, isi ulang dari Yahoo ✅ commit a6a3d61 (9211 bar nyata)
- [x] T0.3 Jalankan `idx:import-dataset` penuh + `idx:backfill-gap` — ≥900 emiten di historical_prices ✅ (958 emiten, 1.087.400 bar, verifikasi 3 saham acak BBCA/TLKM/ASII cocok 100% dgn Yahoo Finance)
- [x] T0.4 Rapikan emas — satu simbol kanonik XAUUSD, arsipkan duplikat, candle Comex real (GC=F), label "Gold Futures (GC=F), bukan spot", bukan simulasi. ✅ commit 6067d5b
- [x] T0.5 Audit 7 perbaikan Tahap 1 dengan bukti ✅ (lihat tabel audit di bawah)
- [x] T0.6 `php artisan test` hijau dan `npm run build` sukses ✅ (34 test passed, 9.970 assertions, build vite production sukses)

### Tabel Audit T0.5 — 7 Perbaikan Tahap 1

| # | Item | Status | Bukti (file:baris) | Catatan |
|---|------|--------|---------------------|---------|
| 1 | Nav atas di semua lebar viewport | ✅ OK | `layouts/app.blade.php:474` — `sticky top-0 z-40` wrapper membungkus Ticker Bar + Navbar. Mobile: `:770` `lg:hidden snap-x overflow-x-auto`. Desktop: `:706` `hidden lg:flex`. | Pinned di atas, tidak bergeser ke bawah. |
| 2 | Efek hover tombol & link | ✅ OK | `layouts/app.blade.php:135-155` — `.btn:hover translateY(-1.5px) box-shadow`. `.btn-primary:hover :210`, `.btn-secondary:hover :226`, `.btn-ghost:hover :260`, `.btn-icon:hover :285`, `.pill:hover :325`. Dark mode glow `:148`. | Semua elemen interaktif memiliki transisi 150ms + shadow hover. |
| 3 | Chart IHSG realtime + candle valid | ✅ OK | `dashboard.blade.php:807` — `fetch('/api/v1/candles/IHSG?tf=${this.timeframe}')`. Polling 5s: `:893` `fetch('/api/v1/candles/IHSG?tf=5m')`. LightweightCharts candlestick/line/area: `:759-870`. OHLC tooltip: `:280-295`. | Data dari Yahoo Finance via MarketDataManager, bukan simulasi. |
| 4 | Sparkline watchlist hanya hari ini (1D) | ✅ DIPERBAIKI | `dashboard.blade.php:530` — diubah dari `range=1M` → `range=1D`. Backend `MarketDataManager:453-475` filter intraday 5m candle hanya hari perdagangan terakhir (WIB). | Sebelumnya salah pakai 1M (22 hari), sekarang benar 1D intraday. |
| 5 | Market movers dari data live | ✅ OK | `MarketDataManager.php:619-680` — Prioritas 1: GoAPI `getTopGainer()`/`getTopLoser()`/`getTrending()` + Yahoo batch quotes. Prioritas 2: fallback DB `stocks` table. Filter board/harga/volume: `LiveMarketController:340-360`. ARA/ARB badge: `:370-400`. | Data real dari GoAPI + Yahoo, bukan simulasi. |
| 6 | Grafik multi-saham watchlist (2x2 grid) | ✅ OK | `stocks/show.blade.php:388-520` — Toggle Single vs Multi-Grid 2x2. 4 pane: `:481` Daily 1D, `:493` Intraday 15m, `:505` IHSG benchmark, `:517` Hourly 1H. JS init: `:1453-1530` `initGridCharts()` dengan ResizeObserver. Watchlist tab strip: `:34-68` chip buttons + `switchStock()` AJAX. | Lengkap dengan 4 pane sinkron dan navigasi asinkron. |
| 7 | 7 menu di Web/Tablet/HP | ✅ OK | Desktop `layouts/app.blade.php:706-728`: Dashboard, Grafik & Analisa, Sinyal Akurat, Screener, Portofolio, Paper Trading, Backtester. Mobile `:770-800`: 7 menu identik dengan `snap-x` horizontal scroll. Active state: `bg-brand text-white` (mobile), `border-b-2 border-brand` (desktop). | 7 menu konsisten di semua viewport. |
