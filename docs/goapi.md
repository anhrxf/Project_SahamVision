# GoAPI — Stock Market IDX (ringkasan dokumentasi resmi)

Base URL : `https://api.goapi.io`
Auth     : header `X-API-KEY: <GOAPI_KEY dari .env>` dan `accept: application/json`
(Autentikasi lewat HEADER, bukan query string.) Key TIDAK boleh ditulis di file ini.

Bentuk respons umum: `{ "status": "success", "message": "...", "data": { ... } }`

| # | Endpoint | Params | Isi `data` |
|---|---|---|---|
| 1 | `GET /stock/idx/companies` | — | `count` (±947), `results[]`: `symbol, name, logo` |
| 2 | `GET /stock/idx/{symbol}/profile` | — | profil lengkap: `name, symbol, about, sector_name, sub_sector_name, industry_name, ipo_listing_date, status, is_suspended, outstanding_shares, special_notations, logo, directors[], commissioners[], shareholders[] ...` |
| 3 | `GET /stock/idx/indices` | — | `results[]`: `symbol, description, price{date,open,high,low,close,volume,change,change_pct}` |
| 4 | `GET /stock/idx/index/{idx-symbol}/items` | contoh `LQ45` | `results[]` berupa array kode saham |
| 5 | `GET /stock/idx/prices?symbols=A,B,C` | `symbols` wajib, **maks 50**, dipisah koma | `results[]`: `symbol, company{symbol,name,logo}, date, open, high, low, close, volume, change, change_pct` |
| 6 | `GET /stock/idx/{symbol}/historical?from=YYYY-MM-DD&to=YYYY-MM-DD` | `from`,`to` wajib; default 1 bulan; **maks rentang 1 tahun** | `results[]` (terbaru dulu): `symbol, date, open, high, low, close, volume` |
| 7 | `GET /stock/idx/trending` | — | `results[]`: `symbol, close, change, percent, company{}` |
| 8 | `GET /stock/idx/top_gainer` | — | `results[]`: `symbol, close, change, percent, company{}` |
| 9 | `GET /stock/idx/top_loser` | — | sama dengan top_gainer |
| 10 | `GET /stock/idx/brokers` | — | `results[]`: `code, name` |
| 11 | `GET /stock/idx/{symbol}/broker_summary?date=YYYY-MM-DD&investor=LOCAL\|FOREIGN\|ALL` | `date`, `investor` wajib | `results[]`: `broker{code,name}, code, date, side(BUY/SELL), lot, value, transaction_type(NET), investor, avg, symbol` |

## Catatan penting untuk implementasi
- Data harga GoAPI bersifat **harian** (satu `date` per saham, tanpa jam). Tidak ada candle intraday dan tidak ada tick realtime. Jadi GoAPI BUKAN sumber untuk chart realtime atau mini chart harian; itu tugas Yahoo.
- `top_gainer`/`top_loser`/`trending` hanya memuat `close, change, percent`: tanpa volume, value, maupun open/high/low. Untuk kolom itu lengkapi dari `prices`.
- Rentang `historical` maksimal 1 tahun per request: untuk rentang lebih panjang, pecah per 12 bulan.
- Contoh respons di dokumentasi bertanggal 2025 (hanya ilustrasi). Jangan dijadikan data nyata.
- Kuota Free Trial: belum diketahui. Isi di sini setelah dicek: `____ request/hari, ____ request/menit`.