# SahamVision Pro — Progress Tracker

## PROMPT 0 — Tutup sisa Tahap 1

- [x] T0.1 Hapus jalur simulasi (generateCandlesForStock, generateOrderbook, getRunningTrades, SeedOrderBookProvider simulasi, dummyBacktestResult) ✅ commit 5a91837
- [x] T0.2 Buat `php artisan market:purge-simulated` — hapus historical_prices simulasi, isi ulang dari Yahoo ✅ commit a6a3d61 (9211 bar nyata)
- [x] T0.3 Jalankan `idx:import-dataset` penuh + `idx:backfill-gap` — ≥900 emiten di historical_prices ✅ (958 emiten, 1.087.400 bar, verifikasi 3 saham acak BBCA/TLKM/ASII cocok 100% dgn Yahoo Finance)
- [x] T0.4 Rapikan emas — satu simbol kanonik XAUUSD, arsipkan duplikat, candle Comex real (GC=F), label "Gold Futures (GC=F), bukan spot", bukan simulasi. ✅ commit pending
- [ ] T0.5 Audit 7 perbaikan Tahap 1 dengan bukti
- [ ] T0.6 `php artisan test` hijau dan `npm run build` sukses
