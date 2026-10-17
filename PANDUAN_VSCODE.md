# Panduan Menjalankan & Mengembangkan Proyek di VSCode
## SahamVision Pro — Sistem Analisa Saham & Trading Presisi Tinggi

Selamat datang di proyek **SahamVision Pro**! Proyek ini telah dikonfigurasi secara lengkap untuk environment **Laravel 11** dan terintegrasi langsung dengan **Visual Studio Code (VSCode)** di Windows.

---

### 1. Cara Menjalankan Aplikasi di VSCode

#### Cara Tercepat (1 Klik via VSCode Task):
1. Tekan tombol shortcut `Ctrl + Shift + B` di VSCode.
2. Server Laravel akan otomatis aktif di:
   👉 **http://127.0.0.1:8000**
3. Buka browser dan kunjungi `http://127.0.0.1:8000`.

#### Cara Melalui Terminal VSCode (`Ctrl + ~`):
Ketik perintah berikut di terminal PowerShell VSCode:
```powershell
php artisan serve
```

---

### 2. Fitur Utama Platform SahamVision Pro

1. **Dashboard Eksekutif (`/`)**
   - Ticker harga live IHSG, saham bluechip (BBCA, BBRI, BMRI, TLKM), US Tech (NVDA, AAPL, TSLA), Emas (XAU), & Bitcoin.
   - Sinyal aktif dengan tingkat akurasi &ge; 75%.
   - Indeks Sentimen Pasar (Fear & Greed Index).
   - Top Gainers, Losers, dan Akumulasi Bandar (Bandarmologi).

2. **Analisa Saham Presisi Tinggi (`/stocks/{symbol}`)**
   - Masukkan kode saham seperti `BBCA`, `BBRI`, `NVDA`, `BTC-USD`.
   - **Skor Akurasi Konfluensi (0 - 100%)**: Skor terbobot multi-faktor.
   - **Trade Action Plan**: Rekomendasi level Entry, Invalidation Stop Loss, Target TP 1, TP 2, TP 3, dan rasio Risk/Reward.
   - **Kalkulator Manajemen Risiko (Position Sizing)**: Masukkan modal trading & toleransi risiko (1-2%), sistem otomatis menghitung jumlah lot saham yang aman untuk dibeli.
   - **Matriks Indikator**: EMA 20/50/200, RSI 14 & Divergence, MACD Histogram, Stochastic, Bollinger Bands Squeeze, ATR.
   - **Bandarmologi & Foreign Flow**: Pelacakan aliran dana asing dan rasio akumulasi broker institusi vs ritel.

3. **Pusat Sinyal Trading Akurat (`/signals`)**
   - Filter sinyal berdasarkan pasar (IDX, US Stock, Crypto, Emas).
   - Filter berdasarkan tingkat akurasi (75%+, 85%+, 90%+).
   - Statistik performa sinyal (Historical Win Rate 84.6%, Avg RRR 1:2.4).

4. **Screener & Pemindai Saham (`/screener`)**
   - 🚀 **Golden Cross Breakout**
   - 💎 **RSI Oversold Rebound** (Pembalikan tren dari harga jenuh jual)
   - 🐋 **Akumulasi Bandar / Asing** (Foreign Net Buy masif)
   - ⚡ **Akurasi Tertinggi (&ge; 88%)**

5. **Terminal Paper Trading Virtual (`/paper-trading`)**
   - Saldo virtual awal **Rp 100.000.000**.
   - Simulasi jual/beli tanpa modal nyata untuk membuktikan akurasi sinyal.
   - Perhitungan otomatis Floating Profit/Loss (PnL) dan Realized Return.
   - 1-Klik tombol "Eksekusi Sinyal" langsung dari halaman analisa saham.

6. **Backtester Strategi Historis (`/backtest`)**
   - Uji strategi trading pada data historis hingga 360 hari.
   - Menghasilkan visualisasi **Kurva Ekuitas (Equity Curve)**, Win Rate %, Profit Factor, dan Maximum Drawdown.
   - Buku jurnal transaksi (Trade Log) transparan untuk setiap transaksi.

---

### 3. Perintah Bermanfaat Artisan

| Perintah | Deskripsi |
| :--- | :--- |
| `php artisan serve` | Menjalankan web server lokal di port 8000 |
| `php artisan stock:sync` | Menghitung ulang indikator teknikal & sinkronisasi sinyal |
| `php artisan migrate:fresh --seed` | Mereset database dan meng-generate ulang 180 hari candle historis |

---

### 4. Ekstensi VSCode yang Direkomendasikan
Buka menu Extensions (`Ctrl + Shift + X`) di VSCode dan instal:
- **PHP Intelephense** (`bmewburn.vscode-intelephense-client`)
- **Laravel Blade Snippets** (`onecentlin.laravel-blade`)
- **Laravel Extra Intellisense** (`amiralizadeh9480.laravel-extra-intellisense`)
- **Tailwind CSS IntelliSense** (`bradlc.vscode-tailwindcss`)

Selamat melakukan analisa dan trading dengan akurasi tinggi bersama SahamVision Pro!
