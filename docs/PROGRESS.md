# SahamVision Pro — Progress Tracker

## PROMPT 0 — Tutup sisa Tahap 1

- [x] T0.1 Hapus jalur simulasi (generateCandlesForStock, generateOrderbook, getRunningTrades, SeedOrderBookProvider simulasi, dummyBacktestResult) ✅ commit 5a91837
- [ ] T0.2 Buat `php artisan market:purge-simulated` — hapus historical_prices simulasi, isi ulang dari Yahoo
- [ ] T0.3 Jalankan `idx:import-dataset` penuh + `idx:backfill-gap` — ≥900 emiten di historical_prices
- [ ] T0.4 Rapikan emas — satu simbol kanonik XAUUSD, arsipkan duplikat
- [ ] T0.5 Audit 7 perbaikan Tahap 1 dengan bukti
- [ ] T0.6 `php artisan test` hijau dan `npm run build` sukses
