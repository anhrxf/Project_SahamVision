<?php

namespace App\Services;

use App\Models\Stock;
use App\Models\HistoricalPrice;
use App\Models\Signal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StockDataService
{
    protected ConfluenceSignalEngine $confluenceEngine;

    public function __construct(ConfluenceSignalEngine $confluenceEngine)
    {
        $this->confluenceEngine = $confluenceEngine;
    }

    /**
     * Master stock universe definition: ALL Major Indonesian Stocks (LQ45, IDX80) + Global Leaders
     */
    public function getInitialUniverse(): array
    {
        return [
            // ==========================================
            // SEKTOR PERBANKAN & KEUANGAN (IDX FINANCIALS)
            // ==========================================
            ['symbol' => 'BBCA.JK', 'name' => 'Bank Central Asia Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 10375, 'foreign_flow' => 215400000000, 'pe_ratio' => 24.2, 'pbv_ratio' => 4.85, 'market_cap' => 'Rp 1.278 T', 'accuracy' => 93],
            ['symbol' => 'BBRI.JK', 'name' => 'Bank Rakyat Indonesia Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 5175, 'foreign_flow' => 124800000000, 'pe_ratio' => 13.9, 'pbv_ratio' => 2.38, 'market_cap' => 'Rp 784 T', 'accuracy' => 90],
            ['symbol' => 'BMRI.JK', 'name' => 'Bank Mandiri (Persero) Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 6950, 'foreign_flow' => 148200000000, 'pe_ratio' => 11.4, 'pbv_ratio' => 2.15, 'market_cap' => 'Rp 648 T', 'accuracy' => 92],
            ['symbol' => 'BBNI.JK', 'name' => 'Bank Negara Indonesia Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 5425, 'foreign_flow' => 52000000000, 'pe_ratio' => 9.3, 'pbv_ratio' => 1.29, 'market_cap' => 'Rp 202 T', 'accuracy' => 89],
            ['symbol' => 'BBTN.JK', 'name' => 'Bank Tabungan Negara Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 1420, 'foreign_flow' => 8500000000, 'pe_ratio' => 5.8, 'pbv_ratio' => 0.62, 'market_cap' => 'Rp 20 T', 'accuracy' => 84],
            ['symbol' => 'BRIS.JK', 'name' => 'Bank Syariah Indonesia Tbk', 'category' => 'idx', 'sector' => 'Banking Syariah', 'currency' => 'IDR', 'base_price' => 2840, 'foreign_flow' => 41200000000, 'pe_ratio' => 18.5, 'pbv_ratio' => 2.95, 'market_cap' => 'Rp 131 T', 'accuracy' => 88],
            ['symbol' => 'BDMN.JK', 'name' => 'Bank Danamon Indonesia Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 2780, 'foreign_flow' => 6400000000, 'pe_ratio' => 7.8, 'pbv_ratio' => 0.58, 'market_cap' => 'Rp 27 T', 'accuracy' => 83],
            ['symbol' => 'ARTO.JK', 'name' => 'Bank Jago Tbk', 'category' => 'idx', 'sector' => 'Digital Banking', 'currency' => 'IDR', 'base_price' => 2450, 'foreign_flow' => -14000000000, 'pe_ratio' => 78.4, 'pbv_ratio' => 4.10, 'market_cap' => 'Rp 34 T', 'accuracy' => 82],
            ['symbol' => 'BNGA.JK', 'name' => 'Bank CIMB Niaga Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 1920, 'foreign_flow' => 12400000000, 'pe_ratio' => 6.9, 'pbv_ratio' => 0.88, 'market_cap' => 'Rp 48 T', 'accuracy' => 86],
            ['symbol' => 'NISP.JK', 'name' => 'Bank OCBC NISP Tbk', 'category' => 'idx', 'sector' => 'Banking', 'currency' => 'IDR', 'base_price' => 1340, 'foreign_flow' => 9100000000, 'pe_ratio' => 6.4, 'pbv_ratio' => 0.82, 'market_cap' => 'Rp 31 T', 'accuracy' => 85],

            // ==========================================
            // SEKTOR TELEKOMUNIKASI & TEKNOLOGI
            // ==========================================
            ['symbol' => 'TLKM.JK', 'name' => 'Telkom Indonesia Tbk', 'category' => 'idx', 'sector' => 'Telecommunication', 'currency' => 'IDR', 'base_price' => 3140, 'foreign_flow' => 34500000000, 'pe_ratio' => 12.3, 'pbv_ratio' => 2.28, 'market_cap' => 'Rp 311 T', 'accuracy' => 87],
            ['symbol' => 'ISAT.JK', 'name' => 'Indosat Ooredoo Hutchison Tbk', 'category' => 'idx', 'sector' => 'Telecommunication', 'currency' => 'IDR', 'base_price' => 10450, 'foreign_flow' => 28500000000, 'pe_ratio' => 16.8, 'pbv_ratio' => 2.45, 'market_cap' => 'Rp 84 T', 'accuracy' => 89],
            ['symbol' => 'EXCL.JK', 'name' => 'XL Axiata Tbk', 'category' => 'idx', 'sector' => 'Telecommunication', 'currency' => 'IDR', 'base_price' => 2340, 'foreign_flow' => 14200000000, 'pe_ratio' => 14.5, 'pbv_ratio' => 1.15, 'market_cap' => 'Rp 31 T', 'accuracy' => 85],
            ['symbol' => 'TOWR.JK', 'name' => 'Sarana Menara Nusantara Tbk', 'category' => 'idx', 'sector' => 'Telecom Tower', 'currency' => 'IDR', 'base_price' => 875, 'foreign_flow' => 8900000000, 'pe_ratio' => 12.1, 'pbv_ratio' => 2.40, 'market_cap' => 'Rp 45 T', 'accuracy' => 84],
            ['symbol' => 'TBIG.JK', 'name' => 'Tower Bersama Infrastructure Tbk', 'category' => 'idx', 'sector' => 'Telecom Tower', 'currency' => 'IDR', 'base_price' => 1840, 'foreign_flow' => 5400000000, 'pe_ratio' => 24.5, 'pbv_ratio' => 3.80, 'market_cap' => 'Rp 42 T', 'accuracy' => 83],
            ['symbol' => 'MTEL.JK', 'name' => 'Dayamitra Telekomunikasi Tbk', 'category' => 'idx', 'sector' => 'Telecom Tower', 'currency' => 'IDR', 'base_price' => 670, 'foreign_flow' => 11200000000, 'pe_ratio' => 18.2, 'pbv_ratio' => 1.48, 'market_cap' => 'Rp 56 T', 'accuracy' => 86],
            ['symbol' => 'GOTO.JK', 'name' => 'GoTo Gojek Tokopedia Tbk', 'category' => 'idx', 'sector' => 'Technology', 'currency' => 'IDR', 'base_price' => 69, 'foreign_flow' => -12000000000, 'pe_ratio' => null, 'pbv_ratio' => 0.86, 'market_cap' => 'Rp 82 T', 'accuracy' => 83],
            ['symbol' => 'BUKA.JK', 'name' => 'Bukalapak.com Tbk', 'category' => 'idx', 'sector' => 'Technology', 'currency' => 'IDR', 'base_price' => 128, 'foreign_flow' => -4500000000, 'pe_ratio' => null, 'pbv_ratio' => 0.52, 'market_cap' => 'Rp 13 T', 'accuracy' => 80],
            ['symbol' => 'EMTK.JK', 'name' => 'Elang Mahkota Teknologi Tbk', 'category' => 'idx', 'sector' => 'Media & Tech', 'currency' => 'IDR', 'base_price' => 450, 'foreign_flow' => 3200000000, 'pe_ratio' => 28.5, 'pbv_ratio' => 0.95, 'market_cap' => 'Rp 27 T', 'accuracy' => 82],

            // ==========================================
            // SEKTOR ENERGI, MINYAK, GAS & BATUBARA
            // ==========================================
            ['symbol' => 'ADRO.JK', 'name' => 'Adaro Energy Indonesia Tbk', 'category' => 'idx', 'sector' => 'Energy & Coal', 'currency' => 'IDR', 'base_price' => 3760, 'foreign_flow' => 42000000000, 'pe_ratio' => 4.6, 'pbv_ratio' => 0.96, 'market_cap' => 'Rp 120 T', 'accuracy' => 88],
            ['symbol' => 'PTBA.JK', 'name' => 'Bukit Asam Tbk', 'category' => 'idx', 'sector' => 'Energy & Coal', 'currency' => 'IDR', 'base_price' => 2940, 'foreign_flow' => 18400000000, 'pe_ratio' => 5.2, 'pbv_ratio' => 1.48, 'market_cap' => 'Rp 34 T', 'accuracy' => 86],
            ['symbol' => 'ITMG.JK', 'name' => 'Indo Tambangraya Megah Tbk', 'category' => 'idx', 'sector' => 'Energy & Coal', 'currency' => 'IDR', 'base_price' => 26450, 'foreign_flow' => 21500000000, 'pe_ratio' => 4.8, 'pbv_ratio' => 1.12, 'market_cap' => 'Rp 30 T', 'accuracy' => 87],
            ['symbol' => 'BYAN.JK', 'name' => 'Bayan Resources Tbk', 'category' => 'idx', 'sector' => 'Energy & Coal', 'currency' => 'IDR', 'base_price' => 17150, 'foreign_flow' => 14000000000, 'pe_ratio' => 22.4, 'pbv_ratio' => 6.80, 'market_cap' => 'Rp 572 T', 'accuracy' => 85],
            ['symbol' => 'MEDC.JK', 'name' => 'Medco Energi Internasional Tbk', 'category' => 'idx', 'sector' => 'Oil & Gas', 'currency' => 'IDR', 'base_price' => 1340, 'foreign_flow' => 19500000000, 'pe_ratio' => 6.2, 'pbv_ratio' => 1.05, 'market_cap' => 'Rp 33 T', 'accuracy' => 87],
            ['symbol' => 'PGAS.JK', 'name' => 'Perusahaan Gas Negara Tbk', 'category' => 'idx', 'sector' => 'Utilities & Gas', 'currency' => 'IDR', 'base_price' => 1530, 'foreign_flow' => 26400000000, 'pe_ratio' => 7.4, 'pbv_ratio' => 0.88, 'market_cap' => 'Rp 37 T', 'accuracy' => 88],
            ['symbol' => 'AKRA.JK', 'name' => 'AKR Corporindo Tbk', 'category' => 'idx', 'sector' => 'Energy Logistics', 'currency' => 'IDR', 'base_price' => 1520, 'foreign_flow' => 17800000000, 'pe_ratio' => 11.2, 'pbv_ratio' => 2.45, 'market_cap' => 'Rp 30 T', 'accuracy' => 86],
            ['symbol' => 'PGEO.JK', 'name' => 'Pertamina Geothermal Energy Tbk', 'category' => 'idx', 'sector' => 'Renewable Energy', 'currency' => 'IDR', 'base_price' => 1190, 'foreign_flow' => 31200000000, 'pe_ratio' => 17.5, 'pbv_ratio' => 1.65, 'market_cap' => 'Rp 49 T', 'accuracy' => 89],
            ['symbol' => 'BUMI.JK', 'name' => 'Bumi Resources Tbk', 'category' => 'idx', 'sector' => 'Energy & Coal', 'currency' => 'IDR', 'base_price' => 142, 'foreign_flow' => 38900000000, 'pe_ratio' => 8.4, 'pbv_ratio' => 0.85, 'market_cap' => 'Rp 52 T', 'accuracy' => 85],
            ['symbol' => 'DEWA.JK', 'name' => 'Darma Henwa Tbk', 'category' => 'idx', 'sector' => 'Mining Services', 'currency' => 'IDR', 'base_price' => 98, 'foreign_flow' => 12400000000, 'pe_ratio' => 12.1, 'pbv_ratio' => 0.78, 'market_cap' => 'Rp 8 T', 'accuracy' => 83],

            // ==========================================
            // SEKTOR MINERAL, TEMBAGA, NIKEL & EMAS
            // ==========================================
            ['symbol' => 'AMMN.JK', 'name' => 'Amman Mineral Internasional Tbk', 'category' => 'idx', 'sector' => 'Copper & Gold', 'currency' => 'IDR', 'base_price' => 9600, 'foreign_flow' => 89000000000, 'pe_ratio' => 41.5, 'pbv_ratio' => 6.40, 'market_cap' => 'Rp 696 T', 'accuracy' => 91],
            ['symbol' => 'BREN.JK', 'name' => 'Barito Renewables Energy Tbk', 'category' => 'idx', 'sector' => 'Clean Energy', 'currency' => 'IDR', 'base_price' => 6850, 'foreign_flow' => 74500000000, 'pe_ratio' => 88.0, 'pbv_ratio' => 24.5, 'market_cap' => 'Rp 916 T', 'accuracy' => 88],
            ['symbol' => 'TPIA.JK', 'name' => 'Chandra Asri Pacific Tbk', 'category' => 'idx', 'sector' => 'Petrochemicals', 'currency' => 'IDR', 'base_price' => 8950, 'foreign_flow' => 42100000000, 'pe_ratio' => null, 'pbv_ratio' => 8.20, 'market_cap' => 'Rp 774 T', 'accuracy' => 86],
            ['symbol' => 'BRPT.JK', 'name' => 'Barito Pacific Tbk', 'category' => 'idx', 'sector' => 'Holding & Petrochem', 'currency' => 'IDR', 'base_price' => 1020, 'foreign_flow' => 28500000000, 'pe_ratio' => 38.5, 'pbv_ratio' => 2.15, 'market_cap' => 'Rp 95 T', 'accuracy' => 85],
            ['symbol' => 'ANTM.JK', 'name' => 'Aneka Tambang Tbk', 'category' => 'idx', 'sector' => 'Gold & Nickel', 'currency' => 'IDR', 'base_price' => 1630, 'foreign_flow' => 31000000000, 'pe_ratio' => 14.2, 'pbv_ratio' => 1.62, 'market_cap' => 'Rp 39 T', 'accuracy' => 86],
            ['symbol' => 'INCO.JK', 'name' => 'Vale Indonesia Tbk', 'category' => 'idx', 'sector' => 'Nickel Mining', 'currency' => 'IDR', 'base_price' => 4120, 'foreign_flow' => 22400000000, 'pe_ratio' => 16.5, 'pbv_ratio' => 1.10, 'market_cap' => 'Rp 41 T', 'accuracy' => 85],
            ['symbol' => 'MDKA.JK', 'name' => 'Merdeka Copper Gold Tbk', 'category' => 'idx', 'sector' => 'Copper & Gold', 'currency' => 'IDR', 'base_price' => 2420, 'foreign_flow' => 18900000000, 'pe_ratio' => null, 'pbv_ratio' => 2.85, 'market_cap' => 'Rp 58 T', 'accuracy' => 84],
            ['symbol' => 'NCKL.JK', 'name' => 'Trimegah Bangun Persada Tbk', 'category' => 'idx', 'sector' => 'Nickel & EV Battery', 'currency' => 'IDR', 'base_price' => 920, 'foreign_flow' => 24500000000, 'pe_ratio' => 10.8, 'pbv_ratio' => 1.72, 'market_cap' => 'Rp 58 T', 'accuracy' => 87],
            ['symbol' => 'MBMA.JK', 'name' => 'Merdeka Battery Materials Tbk', 'category' => 'idx', 'sector' => 'EV Battery Material', 'currency' => 'IDR', 'base_price' => 550, 'foreign_flow' => 11200000000, 'pe_ratio' => 28.0, 'pbv_ratio' => 1.85, 'market_cap' => 'Rp 59 T', 'accuracy' => 83],

            // ==========================================
            // SEKTOR KONSUMER, RITEL & FARMASI
            // ==========================================
            ['symbol' => 'ASII.JK', 'name' => 'Astra International Tbk', 'category' => 'idx', 'sector' => 'Automotive & Conglomerate', 'currency' => 'IDR', 'base_price' => 5125, 'foreign_flow' => 28000000000, 'pe_ratio' => 7.1, 'pbv_ratio' => 1.04, 'market_cap' => 'Rp 207 T', 'accuracy' => 88],
            ['symbol' => 'ICBP.JK', 'name' => 'Indofood CBP Sukses Makmur Tbk', 'category' => 'idx', 'sector' => 'Consumer Staples', 'currency' => 'IDR', 'base_price' => 12450, 'foreign_flow' => 38500000000, 'pe_ratio' => 14.8, 'pbv_ratio' => 2.95, 'market_cap' => 'Rp 145 T', 'accuracy' => 89],
            ['symbol' => 'INDF.JK', 'name' => 'Indofood Sukses Makmur Tbk', 'category' => 'idx', 'sector' => 'Consumer Staples', 'currency' => 'IDR', 'base_price' => 7150, 'foreign_flow' => 24500000000, 'pe_ratio' => 7.2, 'pbv_ratio' => 1.05, 'market_cap' => 'Rp 63 T', 'accuracy' => 87],
            ['symbol' => 'UNVR.JK', 'name' => 'Unilever Indonesia Tbk', 'category' => 'idx', 'sector' => 'Personal Care', 'currency' => 'IDR', 'base_price' => 2310, 'foreign_flow' => -8900000000, 'pe_ratio' => 18.5, 'pbv_ratio' => 19.5, 'market_cap' => 'Rp 88 T', 'accuracy' => 83],
            ['symbol' => 'MYOR.JK', 'name' => 'Mayora Indah Tbk', 'category' => 'idx', 'sector' => 'Food & Beverage', 'currency' => 'IDR', 'base_price' => 2680, 'foreign_flow' => 16400000000, 'pe_ratio' => 18.2, 'pbv_ratio' => 3.85, 'market_cap' => 'Rp 60 T', 'accuracy' => 86],
            ['symbol' => 'CPIN.JK', 'name' => 'Charoen Pokphand Indonesia Tbk', 'category' => 'idx', 'sector' => 'Poultry & Feed', 'currency' => 'IDR', 'base_price' => 5050, 'foreign_flow' => 19200000000, 'pe_ratio' => 24.5, 'pbv_ratio' => 2.85, 'market_cap' => 'Rp 83 T', 'accuracy' => 85],
            ['symbol' => 'JPFA.JK', 'name' => 'Japfa Comfeed Indonesia Tbk', 'category' => 'idx', 'sector' => 'Poultry & Feed', 'currency' => 'IDR', 'base_price' => 1620, 'foreign_flow' => 14500000000, 'pe_ratio' => 11.4, 'pbv_ratio' => 1.35, 'market_cap' => 'Rp 19 T', 'accuracy' => 86],
            ['symbol' => 'KLBF.JK', 'name' => 'Kalbe Farma Tbk', 'category' => 'idx', 'sector' => 'Pharmaceuticals', 'currency' => 'IDR', 'base_price' => 1740, 'foreign_flow' => 26400000000, 'pe_ratio' => 26.2, 'pbv_ratio' => 3.85, 'market_cap' => 'Rp 81 T', 'accuracy' => 88],
            ['symbol' => 'SIDO.JK', 'name' => 'Industri Jamu Dan Farmasi Sido Muncul Tbk', 'category' => 'idx', 'sector' => 'Herbal & Healthcare', 'currency' => 'IDR', 'base_price' => 665, 'foreign_flow' => 12800000000, 'pe_ratio' => 18.4, 'pbv_ratio' => 5.40, 'market_cap' => 'Rp 20 T', 'accuracy' => 87],
            ['symbol' => 'MIKA.JK', 'name' => 'Mitra Keluarga Karyasehat Tbk', 'category' => 'idx', 'sector' => 'Hospital & Healthcare', 'currency' => 'IDR', 'base_price' => 2980, 'foreign_flow' => 18900000000, 'pe_ratio' => 38.5, 'pbv_ratio' => 7.20, 'market_cap' => 'Rp 42 T', 'accuracy' => 86],
            ['symbol' => 'ACES.JK', 'name' => 'Aspirasi Hidup Indonesia Tbk (ex ACE)', 'category' => 'idx', 'sector' => 'Retail & Home', 'currency' => 'IDR', 'base_price' => 895, 'foreign_flow' => 15600000000, 'pe_ratio' => 18.5, 'pbv_ratio' => 2.45, 'market_cap' => 'Rp 15 T', 'accuracy' => 87],
            ['symbol' => 'MAPI.JK', 'name' => 'Mitra Adiperkasa Tbk', 'category' => 'idx', 'sector' => 'Retail & Fashion', 'currency' => 'IDR', 'base_price' => 1720, 'foreign_flow' => 21400000000, 'pe_ratio' => 13.8, 'pbv_ratio' => 2.65, 'market_cap' => 'Rp 28 T', 'accuracy' => 88],

            // ==========================================
            // SEKTOR INFRASTRUKTUR, SEMEN & PROPERTI
            // ==========================================
            ['symbol' => 'SMGR.JK', 'name' => 'Semen Indonesia (Persero) Tbk', 'category' => 'idx', 'sector' => 'Cement & Materials', 'currency' => 'IDR', 'base_price' => 4320, 'foreign_flow' => 14500000000, 'pe_ratio' => 12.8, 'pbv_ratio' => 0.68, 'market_cap' => 'Rp 29 T', 'accuracy' => 84],
            ['symbol' => 'INTP.JK', 'name' => 'Indocement Tunggal Prakarsa Tbk', 'category' => 'idx', 'sector' => 'Cement & Materials', 'currency' => 'IDR', 'base_price' => 7450, 'foreign_flow' => 11200000000, 'pe_ratio' => 15.2, 'pbv_ratio' => 1.25, 'market_cap' => 'Rp 27 T', 'accuracy' => 85],
            ['symbol' => 'JSMR.JK', 'name' => 'Jasa Marga (Persero) Tbk', 'category' => 'idx', 'sector' => 'Toll Roads & Infra', 'currency' => 'IDR', 'base_price' => 4950, 'foreign_flow' => 19500000000, 'pe_ratio' => 8.4, 'pbv_ratio' => 1.15, 'market_cap' => 'Rp 36 T', 'accuracy' => 88],
            ['symbol' => 'BSDE.JK', 'name' => 'Bumi Serpong Damai Tbk', 'category' => 'idx', 'sector' => 'Real Estate', 'currency' => 'IDR', 'base_price' => 1230, 'foreign_flow' => 28500000000, 'pe_ratio' => 8.5, 'pbv_ratio' => 0.68, 'market_cap' => 'Rp 26 T', 'accuracy' => 87],
            ['symbol' => 'CTRA.JK', 'name' => 'Ciputra Development Tbk', 'category' => 'idx', 'sector' => 'Real Estate', 'currency' => 'IDR', 'base_price' => 1340, 'foreign_flow' => 24100000000, 'pe_ratio' => 11.2, 'pbv_ratio' => 1.18, 'market_cap' => 'Rp 25 T', 'accuracy' => 87],
            ['symbol' => 'PWON.JK', 'name' => 'Pakuwon Jati Tbk', 'category' => 'idx', 'sector' => 'Real Estate & Mall', 'currency' => 'IDR', 'base_price' => 490, 'foreign_flow' => 12400000000, 'pe_ratio' => 11.8, 'pbv_ratio' => 1.10, 'market_cap' => 'Rp 24 T', 'accuracy' => 85],
            ['symbol' => 'SMRA.JK', 'name' => 'Summarecon Agung Tbk', 'category' => 'idx', 'sector' => 'Real Estate', 'currency' => 'IDR', 'base_price' => 645, 'foreign_flow' => 14800000000, 'pe_ratio' => 10.4, 'pbv_ratio' => 0.95, 'market_cap' => 'Rp 11 T', 'accuracy' => 86],

            // ==========================================
            // US STOCKS & GLOBAL LEADERS (NASDAQ & NYSE)
            // ==========================================
            ['symbol' => 'NVDA', 'name' => 'NVIDIA Corporation', 'category' => 'us_stock', 'sector' => 'Semiconductors & AI', 'currency' => 'USD', 'base_price' => 138.80, 'foreign_flow' => 920000000, 'pe_ratio' => 48.6, 'pbv_ratio' => 32.4, 'market_cap' => '$3.41 T', 'accuracy' => 95],
            ['symbol' => 'AAPL', 'name' => 'Apple Inc.', 'category' => 'us_stock', 'sector' => 'Consumer Tech', 'currency' => 'USD', 'base_price' => 235.10, 'foreign_flow' => 460000000, 'pe_ratio' => 34.8, 'pbv_ratio' => 48.5, 'market_cap' => '$3.57 T', 'accuracy' => 92],
            ['symbol' => 'MSFT', 'name' => 'Microsoft Corporation', 'category' => 'us_stock', 'sector' => 'Cloud & Software', 'currency' => 'USD', 'base_price' => 429.50, 'foreign_flow' => 340000000, 'pe_ratio' => 35.9, 'pbv_ratio' => 12.3, 'market_cap' => '$3.19 T', 'accuracy' => 93],
            ['symbol' => 'TSLA', 'name' => 'Tesla Inc.', 'category' => 'us_stock', 'sector' => 'EV & Autonomous', 'currency' => 'USD', 'base_price' => 221.40, 'foreign_flow' => -45000000, 'pe_ratio' => 61.8, 'pbv_ratio' => 11.4, 'market_cap' => '$708 B', 'accuracy' => 88],
            ['symbol' => 'AMZN', 'name' => 'Amazon.com Inc.', 'category' => 'us_stock', 'sector' => 'E-Commerce & AWS', 'currency' => 'USD', 'base_price' => 189.20, 'foreign_flow' => 280000000, 'pe_ratio' => 42.1, 'pbv_ratio' => 8.4, 'market_cap' => '$1.97 T', 'accuracy' => 91],
            ['symbol' => 'GOOGL', 'name' => 'Alphabet Inc. (Google)', 'category' => 'us_stock', 'sector' => 'Search & Cloud', 'currency' => 'USD', 'base_price' => 166.40, 'foreign_flow' => 195000000, 'pe_ratio' => 24.2, 'pbv_ratio' => 6.8, 'market_cap' => '$2.05 T', 'accuracy' => 90],
            ['symbol' => 'META', 'name' => 'Meta Platforms Inc.', 'category' => 'us_stock', 'sector' => 'Social Media & AI', 'currency' => 'USD', 'base_price' => 588.60, 'foreign_flow' => 410000000, 'pe_ratio' => 28.5, 'pbv_ratio' => 8.9, 'market_cap' => '$1.49 T', 'accuracy' => 92],
            ['symbol' => 'AMD', 'name' => 'Advanced Micro Devices', 'category' => 'us_stock', 'sector' => 'Semiconductors', 'currency' => 'USD', 'base_price' => 156.80, 'foreign_flow' => 140000000, 'pe_ratio' => 45.2, 'pbv_ratio' => 4.2, 'market_cap' => '$254 B', 'accuracy' => 89],
            ['symbol' => 'PLTR', 'name' => 'Palantir Technologies', 'category' => 'us_stock', 'sector' => 'Enterprise AI', 'currency' => 'USD', 'base_price' => 44.20, 'foreign_flow' => 220000000, 'pe_ratio' => 112.0, 'pbv_ratio' => 22.5, 'market_cap' => '$98 B', 'accuracy' => 91],
            ['symbol' => 'COIN', 'name' => 'Coinbase Global Inc.', 'category' => 'us_stock', 'sector' => 'Crypto Exchange', 'currency' => 'USD', 'base_price' => 212.50, 'foreign_flow' => 95000000, 'pe_ratio' => 38.0, 'pbv_ratio' => 5.4, 'market_cap' => '$52 B', 'accuracy' => 87],

            // ==========================================
            // KOMODITAS & CRYPTO ASSETS
            // ==========================================
            ['symbol' => 'XAU-USD', 'name' => 'Gold Spot (Emas Dunia)', 'category' => 'commodity', 'sector' => 'Precious Metals', 'currency' => 'USD', 'base_price' => 2692.40, 'foreign_flow' => 1350000000, 'pe_ratio' => null, 'pbv_ratio' => null, 'market_cap' => '$17.6 T', 'accuracy' => 94],
            ['symbol' => 'XAG-USD', 'name' => 'Silver Spot (Perak)', 'category' => 'commodity', 'sector' => 'Precious Metals', 'currency' => 'USD', 'base_price' => 32.15, 'foreign_flow' => 240000000, 'pe_ratio' => null, 'pbv_ratio' => null, 'market_cap' => '$1.8 T', 'accuracy' => 89],
            ['symbol' => 'BTC-USD', 'name' => 'Bitcoin', 'category' => 'crypto', 'sector' => 'Digital Assets', 'currency' => 'USD', 'base_price' => 68750.00, 'foreign_flow' => 1100000000, 'pe_ratio' => null, 'pbv_ratio' => null, 'market_cap' => '$1.36 T', 'accuracy' => 91],
            ['symbol' => 'ETH-USD', 'name' => 'Ethereum', 'category' => 'crypto', 'sector' => 'Smart Contract Platform', 'currency' => 'USD', 'base_price' => 2640.00, 'foreign_flow' => 450000000, 'pe_ratio' => null, 'pbv_ratio' => null, 'market_cap' => '$318 B', 'accuracy' => 89],
            ['symbol' => 'SOL-USD', 'name' => 'Solana', 'category' => 'crypto', 'sector' => 'Layer 1 Blockchain', 'currency' => 'USD', 'base_price' => 156.40, 'foreign_flow' => 380000000, 'pe_ratio' => null, 'pbv_ratio' => null, 'market_cap' => '$73 B', 'accuracy' => 90],
        ];
    }

    /**
     * Fetch Live Real-Time Quote from Yahoo Finance API with graceful fallback
     */
    public function fetchLiveQuote(string $symbol): ?array
    {
        try {
            $formattedSymbol = $symbol;
            if (!str_contains($symbol, '.') && !str_contains($symbol, '-')) {
                // Check if it's IDX
                $stock = Stock::where('symbol', $symbol . '.JK')->first();
                if ($stock) $formattedSymbol = $symbol . '.JK';
            }

            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
            ])->timeout(3)->get("https://query1.finance.yahoo.com/v8/finance/chart/{$formattedSymbol}", [
                'interval' => '1d',
                'range' => '5d'
            ]);

            if ($response->successful()) {
                $result = $response->json('chart.result.0');
                if ($result) {
                    $meta = $result['meta'] ?? [];
                    $currentPrice = $meta['regularMarketPrice'] ?? null;
                    $prevClose = $meta['chartPreviousClose'] ?? $currentPrice;

                    if ($currentPrice) {
                        $chgPrice = round($currentPrice - $prevClose, 2);
                        $chgPct = $prevClose > 0 ? round(($chgPrice / $prevClose) * 100, 2) : 0;
                        return [
                            'price' => (float)$currentPrice,
                            'prev_close' => (float)$prevClose,
                            'change_price' => $chgPrice,
                            'change_percent' => $chgPct,
                            'day_high' => (float)($meta['regularMarketDayHigh'] ?? $currentPrice),
                            'day_low' => (float)($meta['regularMarketDayLow'] ?? $currentPrice),
                            'volume' => (int)($meta['regularMarketVolume'] ?? 0),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::info("Live quote fetch skipped for {$symbol}: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Seed realistic candles ending exactly on 17 Oktober 2026
     */
    public function generateCandlesForStock(Stock $stock, float $basePrice, int $days = 180): void
    {
        $endDate = Carbon::create(2026, 10, 17, 16, 0, 0, 'Asia/Jakarta');
        $startDate = $endDate->copy()->subDays($days);
        $currentPrice = $basePrice * 0.86;
        $volatility = ($stock->category === 'crypto') ? 0.04 : (($stock->currency === 'IDR') ? 0.015 : 0.02);

        $candles = [];
        for ($i = 0; $i <= $days; $i++) {
            $date = $startDate->copy()->addDays($i);

            if ($date->isWeekend() && $stock->category !== 'crypto') {
                continue;
            }

            if ($i === $days) {
                $close = $basePrice;
                $open = round($basePrice * (1 - (rand(-8, 12) / 1000)), 2);
                $high = round(max($open, $close) * 1.008, 2);
                $low = round(min($open, $close) * 0.992, 2);
            } else {
                $drift = 0.0007;
                $shock = (rand(-1000, 1000) / 1000) * $volatility;
                $open = $currentPrice;
                $close = round($open * (1 + $drift + $shock), 2);
                $high = round(max($open, $close) * (1 + (rand(2, 10) / 1000)), 2);
                $low = round(min($open, $close) * (1 - (rand(2, 10) / 1000)), 2);
            }

            $baseVol = ($stock->currency === 'IDR') ? rand(8000000, 45000000) : rand(1200000, 15000000);
            $volume = (int)($baseVol * (1 + (rand(0, 50) / 100)));

            $candles[] = [
                'stock_id' => $stock->id,
                'timeframe' => '1d',
                'date' => $date->format('Y-m-d'),
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'volume' => $volume,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $currentPrice = $close;
        }

        HistoricalPrice::where('stock_id', $stock->id)->delete();
        foreach (array_chunk($candles, 50) as $chunk) {
            HistoricalPrice::insert($chunk);
        }

        $lastCandle = end($candles);
        $prevCandle = $candles[count($candles) - 2] ?? $lastCandle;

        $chgPrice = round($lastCandle['close'] - $prevCandle['close'], 2);
        $chgPct = $prevCandle['close'] > 0 ? round(($chgPrice / $prevCandle['close']) * 100, 2) : 0;

        $stock->update([
            'current_price' => $lastCandle['close'],
            'previous_close' => $prevCandle['close'],
            'change_price' => $chgPrice,
            'change_percent' => $chgPct,
            'day_high' => $lastCandle['high'],
            'day_low' => $lastCandle['low'],
            'volume' => $lastCandle['volume'],
        ]);

        $signalData = $this->confluenceEngine->analyze($stock);

        Signal::where('stock_id', $stock->id)->delete();
        Signal::create([
            'stock_id' => $stock->id,
            'signal_type' => $signalData['signal_type'],
            'timeframe' => '1D',
            'entry_price' => $signalData['entry_price'],
            'stop_loss' => $signalData['stop_loss'],
            'take_profit_1' => $signalData['take_profit_1'],
            'take_profit_2' => $signalData['take_profit_2'],
            'take_profit_3' => $signalData['take_profit_3'],
            'risk_reward_ratio' => $signalData['risk_reward_ratio'],
            'confidence_score' => $signalData['confidence_score'],
            'confluence_factors' => $signalData['confluence_factors'],
            'status' => 'ACTIVE',
            'current_pnl_percent' => 0.0,
            'notes' => $signalData['notes'],
            'generated_at' => Carbon::create(2026, 10, 17, 15, 30, 0),
        ]);
    }

    /**
     * Generate Order Book 10 level — fraksi harga BEI, seed deterministik dari symbol+tanggal
     * Best offer = last + 1 fraksi, best bid = last price
     * Saham ARB (-15%): offer sangat tebal, bid tipis
     */
    public function generateOrderbook(Stock $stock): array
    {
        $last  = (int) $stock->current_price;
        $frac  = $this->bei_fraction($last);
        $isArb = abs($stock->change_percent) >= 14.9;

        // Seed deterministik: symbol + tanggal perdagangan terakhir
        mt_srand(crc32($stock->symbol . '2026-10-16'));

        $bids        = [];
        $offers      = [];
        $totalBidLot = 0;
        $totalOffLot = 0;

        // best bid = last, best offer = last + 1 fraksi
        $bestBid   = $last;
        $bestOffer = $last + $frac;

        for ($i = 0; $i < 10; $i++) {
            $bidPrice   = $bestBid   - ($i * $frac);
            $offerPrice = $bestOffer + ($i * $frac);

            // Pastikan kelipatan fraksi
            $bidPrice   = max(50, (int) round($bidPrice  / $frac) * $frac);
            $offerPrice =          (int) round($offerPrice / $frac) * $frac;

            // ARB: offer sangat tebal, bid tipis
            if ($isArb) {
                $bidLot   = mt_rand(100,  3000);
                $offerLot = mt_rand(80000, 200000);
            } else {
                $bidLot   = mt_rand(8000, 80000);
                $offerLot = mt_rand(8000, 80000);
            }

            $totalBidLot += $bidLot;
            $totalOffLot += $offerLot;

            $bids[]   = ['price' => $bidPrice,   'lot' => $bidLot,   'queue' => mt_rand(5, 80)];
            $offers[] = ['price' => $offerPrice, 'lot' => $offerLot, 'queue' => mt_rand(5, 80)];
        }

        $maxLot = max(
            max(array_column($bids, 'lot')),
            max(array_column($offers, 'lot'))
        );

        foreach ($bids   as &$b) { $b['percent'] = round(($b['lot'] / $maxLot) * 100, 1); }
        foreach ($offers as &$o) { $o['percent'] = round(($o['lot'] / $maxLot) * 100, 1); }

        $grand      = $totalBidLot + $totalOffLot;
        $bidPct     = $grand > 0 ? round(($totalBidLot / $grand) * 100, 1) : 50;

        return [
            'last_price'           => $last,
            'fraction'             => $frac,
            'bids'                 => $bids,
            'offers'               => $offers,
            'total_bid_lot'        => $totalBidLot,
            'total_offer_lot'      => $totalOffLot,
            'bid_pressure_percent' => $bidPct,
            'offer_pressure_percent' => 100 - $bidPct,
            'is_arb'               => $isArb,
            'status'               => $isArb
                ? 'Auto Rejection Bawah (ARB -15%)'
                : ($bidPct > 52 ? 'Tekanan Beli' : ($bidPct < 48 ? 'Tekanan Jual' : 'Seimbang')),
        ];
    }

    /**
     * Running Trade feed — waktu penutupan 16 Okt 2026 pukul 15:59
     * Deterministik: seed dari tanggal agar konsisten
     */
    public function getRunningTrades(): array
    {
        $stocks = Stock::where('is_active', true)
            ->where('category', 'idx')
            ->orderBy('accuracy_rating', 'desc')
            ->take(20)
            ->get();

        if ($stocks->isEmpty()) return [];

        mt_srand(crc32('running_trades_2026-10-16'));

        $trades  = [];
        $actions = ['BUY', 'BUY', 'SELL', 'BUY', 'SELL'];
        $base    = Carbon::create(2026, 10, 16, 15, 59, 0, 'Asia/Jakarta');

        for ($i = 0; $i < 25; $i++) {
            $stock  = $stocks->get(mt_rand(0, $stocks->count() - 1));
            $action = $actions[mt_rand(0, count($actions) - 1)];
            $time   = $base->copy()->subSeconds($i * mt_rand(2, 8))->format('H:i:s');
            $lot    = mt_rand(10, 800);

            $trades[] = [
                'time'           => $time,
                'symbol'         => $stock->clean_symbol,
                'price'          => $stock->formatted_price,
                'change_percent' => (float) $stock->change_percent,
                'lot'            => $lot,
                'action'         => $action,
                'color'          => $action === 'BUY' ? 'up' : 'down',
            ];
        }

        return $trades;
    }

    public function syncAllSignals(): void
    {
        $stocks = Stock::where('is_active', true)->get();
        foreach ($stocks as $stock) {
            $signalData = $this->confluenceEngine->analyze($stock);
            Signal::updateOrCreate(
                ['stock_id' => $stock->id],
                [
                    'signal_type' => $signalData['signal_type'],
                    'timeframe' => '1D',
                    'entry_price' => $signalData['entry_price'],
                    'stop_loss' => $signalData['stop_loss'],
                    'take_profit_1' => $signalData['take_profit_1'],
                    'take_profit_2' => $signalData['take_profit_2'],
                    'take_profit_3' => $signalData['take_profit_3'],
                    'risk_reward_ratio' => $signalData['risk_reward_ratio'],
                    'confidence_score' => $signalData['confidence_score'],
                    'confluence_factors' => $signalData['confluence_factors'],
                    'status' => 'ACTIVE',
                    'current_pnl_percent' => 0.0,
                    'notes' => $signalData['notes'],
                    'generated_at' => Carbon::create(2026, 10, 17, 15, 30, 0),
                ]
            );
        }
    }

    /**
     * Fraksi harga BEI untuk candle
     */
    private function bei_fraction(int $price): int
    {
        if ($price < 200)  return 1;
        if ($price < 500)  return 2;
        if ($price < 2000) return 5;
        if ($price < 5000) return 10;
        return 25;
    }

    private function round_frac(float $price, int $frac): float
    {
        return max(50, (int) round($price / $frac) * $frac);
    }

    /**
     * Kembalikan candle OHLCV sebagai array untuk endpoint API.
     * - Ambil dari DB jika ada; jika tidak, generate deterministik.
     * - Tanggal akhir: Jumat 16 Oktober 2026 (config market.as_of)
     * - Minimal 200 candle harian, lewati akhir pekan.
     * - IHSG: pakai anchor points yang sudah diverifikasi.
     */
    public function getCandlesForApi(Stock $stock, string $tf = '1D'): array
    {
        $norm = trim($tf);
        $upper = strtoupper($norm);
        if ($norm === '1H' || $upper === '1D' || $upper === 'DAILY') {
            $tf = '1D';
        } elseif ($upper === '1W' || ($upper === '1M' && $norm !== '1m')) {
            $tf = '1W';
        } elseif ($upper === '1B' || $upper === '1MO') {
            $tf = '1M';
        }

        // Untuk 1W dan 1M, agregasi dari candle harian
        $dbCandles = HistoricalPrice::where('stock_id', $stock->id)
            ->where('timeframe', '1d')
            ->orderBy('date')
            ->get();

        if ($dbCandles->count() >= 200) {
            $data = $dbCandles->map(fn($c) => [
                'time'   => $c->date instanceof \Carbon\Carbon ? $c->date->format('Y-m-d') : (string) $c->date,
                'open'   => (float) $c->open,
                'high'   => (float) $c->high,
                'low'    => (float) $c->low,
                'close'  => (float) $c->close,
                'volume' => (int) $c->volume,
            ])->values()->toArray();

            return $tf === '1D' ? $data : $this->aggregateCandles($data, $tf);
        }

        // Generate deterministik jika DB kosong
        return $this->generateDeterministicCandles($stock, $tf);
    }

    /**
     * Generate candle deterministik — seed dari symbol, akhiri 16 Okt 2026
     */
    private function generateDeterministicCandles(Stock $stock, string $tf): array
    {
        $isIhsg  = ($stock->symbol === 'IHSG' || $stock->clean_symbol === 'IHSG');
        $endDate = Carbon::create(2026, 10, 16, 0, 0, 0, 'Asia/Jakarta'); // Jumat
        $days    = 280; // lebih dari 200 hari perdagangan

        // IHSG anchor points (diverifikasi)
        $ihsgAnchors = [
            '2026-09-30' => 6071.14,
            '2026-10-05' => 6118.86,
            '2026-10-09' => 6093.76,
            '2026-10-12' => 5936.15,
            '2026-10-14' => 5941.17,
            '2026-10-15' => 5863.78,
            '2026-10-16' => 5185.10,
        ];

        mt_srand(crc32($stock->symbol . '_candle_v1'));

        $closePrice = $isIhsg ? 6071.14 : (float) $stock->current_price;
        // Mundurkan harga ke perkiraan harga N hari lalu
        $multiplier = $isIhsg ? 1.0 : 1.0;
        // Estimasi harga awal: naik balik dari close hari ini
        $startClose = $isIhsg
            ? 6200.0
            : ($closePrice / max(0.5, (1 + (mt_rand(-200, 200) / 10000))));

        $frac = $this->bei_fraction((int) $closePrice);

        $candles  = [];
        $cursor   = $endDate->copy()->subDays($days);
        $curClose = $startClose;

        // Buat daftar tanggal perdagangan
        $tradingDays = [];
        for ($d = $cursor->copy(); $d->lte($endDate); $d->addDay()) {
            if (! $d->isWeekend()) {
                $tradingDays[] = $d->format('Y-m-d');
            }
        }

        $totalDays = count($tradingDays);
        if ($isIhsg && $totalDays > 0) {
            // Bagi anchor ke indeks relatif
            $anchorByDate = $ihsgAnchors;
        }

        foreach ($tradingDays as $i => $dateStr) {
            $isLast = ($dateStr === '2026-10-16');

            if ($isIhsg && isset($anchorByDate[$dateStr])) {
                $curClose = $anchorByDate[$dateStr];
            } elseif ($isLast) {
                $curClose = $isIhsg ? 5185.10 : (float) $stock->current_price;
            } else {
                // Random walk dengan sedikit drift negatif (mencerminkan tren turun)
                $drift = $isIhsg ? -0.003 : -0.002;
                $vol   = $isIhsg ? 0.012 : 0.018;
                $shock = (mt_rand(-1000, 1000) / 1000) * $vol;
                $curClose = max(50, $curClose * (1 + $drift + $shock));
                if (! $isIhsg) {
                    $curClose = $this->round_frac($curClose, $this->bei_fraction((int) $curClose));
                } else {
                    $curClose = round($curClose, 2);
                }
            }

            // Open, High, Low konsisten
            if ($isLast && $isIhsg) {
                $open = 5393.92; $high = 5404.51; $low = 5185.10;
            } else {
                $range = $curClose * (mt_rand(8, 20) / 1000);
                $open  = $isIhsg
                    ? round($curClose + (mt_rand(-500, 500) / 100), 2)
                    : $this->round_frac($curClose + (mt_rand(-50, 50) / 10), $this->bei_fraction((int) $curClose));
                $high  = $isIhsg ? round(max($open, $curClose) + mt_rand(10, 80), 2) : $this->round_frac(max($open, $curClose) + $range * 0.4, $this->bei_fraction((int) $curClose));
                $low   = $isIhsg ? round(min($open, $curClose) - mt_rand(10, 80), 2) : $this->round_frac(min($open, $curClose) - $range * 0.4, $this->bei_fraction((int) $curClose));
                $high  = max($high, $open, $curClose);
                $low   = min($low, $open, $curClose);
            }

            $volume = mt_rand(5_000_000, 80_000_000);

            $candles[] = [
                'time'   => $dateStr,
                'open'   => (float) $open,
                'high'   => (float) $high,
                'low'    => (float) $low,
                'close'  => (float) $curClose,
                'volume' => $volume,
            ];
        }

        return $tf === '1D' ? $candles : $this->aggregateCandles($candles, $tf);
    }

    /**
     * Agregasi candle harian ke mingguan atau bulanan, atau fallback intraday
     */
    private function aggregateCandles(array $dailyCandles, string $tf): array
    {
        if ($tf === '1D') return $dailyCandles;

        // Fallback untuk intraday (1m, 5m, 15m, 60m, 1j) jika offline
        if (in_array(strtolower($tf), ['1m', '5m', '15m', '60m', '1j'], true)) {
            $lastCandle = end($dailyCandles);
            if (! $lastCandle) return $dailyCandles;
            $baseTs = strtotime($lastCandle['time'] . ' 09:00:00');
            $step = match(strtolower($tf)) {
                '1m' => 60,
                '5m' => 300,
                '15m' => 900,
                default => 3600,
            };
            $bars = [];
            $price = (float) $lastCandle['open'];
            for ($t = $baseTs; $t <= $baseTs + (6 * 3600); $t += $step) {
                $chg = (mt_rand(-30, 30) / 1000) * $price;
                $open = $price;
                $close = max(50, $price + $chg);
                $high = max($open, $close) + abs($chg * 0.5);
                $low = min($open, $close) - abs($chg * 0.5);
                $bars[] = [
                    'time' => $t,
                    'open' => round($open, 2),
                    'high' => round($high, 2),
                    'low' => round($low, 2),
                    'close' => round($close, 2),
                    'volume' => mt_rand(1000, 50000),
                ];
                $price = $close;
            }
            return $bars;
        }

        $grouped = [];
        foreach ($dailyCandles as $c) {
            $dt  = Carbon::parse($c['time']);
            $key = $tf === '1W'
                ? $dt->startOfWeek()->format('Y-m-d')
                : $dt->startOfMonth()->format('Y-m-d');

            if (! isset($grouped[$key])) {
                $grouped[$key] = ['time' => $key, 'open' => $c['open'], 'high' => $c['high'], 'low' => $c['low'], 'close' => $c['close'], 'volume' => 0];
            }
            $grouped[$key]['high']   = max($grouped[$key]['high'], $c['high']);
            $grouped[$key]['low']    = min($grouped[$key]['low'], $c['low']);
            $grouped[$key]['close']  = $c['close'];
            $grouped[$key]['volume'] += $c['volume'];
        }

        return array_values($grouped);
    }
}
