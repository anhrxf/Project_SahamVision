<?php

/**
 * Satu-satunya sumber data pasar untuk seluruh aplikasi.
 * Data penutupan Jumat 16 Oktober 2026.
 * Pasar BEI tutup Sabtu-Minggu; buka kembali Senin 19 Oktober 2026.
 */
return [

    'as_of'       => '2026-10-16 15:50 Asia/Jakarta',
    'session'     => 'Penutupan Jumat 16 Okt 2026',
    'timezone'    => 'Asia/Jakarta',

    /* ------------------------------------------------------------------ */
    /* Hari Libur Bursa & Sesi Perdagangan BEI                             */
    /* ------------------------------------------------------------------ */
    'holidays' => [
        '2026-01-01', // Tahun Baru 2026 Masehi
        '2026-01-16', // Isra Mikraj
        '2026-02-17', // Tahun Baru Imlek 2577 Kongzili
        '2026-03-20', // Hari Suci Nyepi
        '2026-03-23', // Cuti Bersama Idul Fitri
        '2026-03-24', // Hari Raya Idul Fitri 1447 H
        '2026-04-03', // Wafat Isa Almasih
        '2026-05-01', // Hari Buruh Internasional
        '2026-05-14', // Kenaikan Isa Almasih
        '2026-05-31', // Hari Raya Waisak
        '2026-06-01', // Hari Lahir Pancasila
        '2026-06-16', // Tahun Baru Islam 1448 H
        '2026-08-17', // Hari Kemerdekaan Republik Indonesia
        '2026-08-25', // Maulid Nabi Muhammad SAW
        '2026-12-25', // Hari Raya Natal
    ],

    'trading_sessions' => [
        'mon_thu' => [
            'session_1' => ['start' => '09:00', 'end' => '12:00'],
            'session_2' => ['start' => '13:30', 'end' => '15:49'],
        ],
        'friday' => [
            'session_1' => ['start' => '09:00', 'end' => '11:30'],
            'session_2' => ['start' => '14:00', 'end' => '15:49'],
        ],
    ],

    // Dihitung dinamis berdasar jam Asia/Jakarta, hari kerja, & libur bursa
    'market_open' => (function () {
        $tz = 'Asia/Jakarta';
        $now = \Carbon\Carbon::now($tz);
        $dow = $now->dayOfWeek;
        if ($dow === \Carbon\Carbon::SATURDAY || $dow === \Carbon\Carbon::SUNDAY) {
            return false;
        }
        $holidays = [
            '2026-01-01', '2026-01-16', '2026-02-17', '2026-03-20', '2026-03-23',
            '2026-03-24', '2026-04-03', '2026-05-01', '2026-05-14', '2026-05-31',
            '2026-06-01', '2026-06-16', '2026-08-17', '2026-08-25', '2026-12-25',
        ];
        if (in_array($now->format('Y-m-d'), $holidays, true)) {
            return false;
        }
        $time = $now->format('H:i');
        if ($dow === \Carbon\Carbon::FRIDAY) {
            return ($time >= '09:00' && $time <= '11:30') || ($time >= '14:00' && $time <= '15:49');
        }
        return ($time >= '09:00' && $time <= '12:00') || ($time >= '13:30' && $time <= '15:49');
    })(),

    'next_open'   => '2026-10-19',
    'orderbook_levels' => 10,

    /* ------------------------------------------------------------------ */
    /* IHSG                                                                 */
    /* ------------------------------------------------------------------ */
    'ihsg' => [
        'close'      => 5185.10,
        'change'     => -678.67,
        'pct'        => -11.57,
        'prev_close' => 5863.78,
        'open'       => 5393.92,
        'high'       => 5404.51,
        'low'        => 5185.10,

        'week_change_pct'  => -14.91,
        'week_prev_close'  => 6093.76,
        'month_change_pct' => -19.50,
        'ytd_change_pct'   => -40.04,

        'breadth_up'      => 11,
        'breadth_down'    => 812,
        'breadth_unchanged' => 140,

        'turnover_display'   => 'Rp 31 T',
        'turnover_value'     => 31_000_000_000_000,
        'volume_display'     => '67,59 Miliar lembar',
        'volume_value'       => 67_590_000_000,
        'market_cap_display' => 'Rp 9.176,8 T',

        'foreign_flow_display' => 'Net Jual Rp 3,34 T',
        'foreign_flow_value'   => -3_340_000_000_000,
        'foreign_ytd_display'  => 'Net Jual YTD Rp 88,19 T',
    ],

    /* ------------------------------------------------------------------ */
    /* USD/IDR                                                              */
    /* ------------------------------------------------------------------ */
    'usdidr' => [
        'rate'    => 18027,
        'display' => '18.027',
    ],

    /* ------------------------------------------------------------------ */
    /* Ticker Bar (5 saham + IHSG + USD/IDR)                               */
    /* ------------------------------------------------------------------ */
    'ticker' => [
        [
            'label'    => 'IHSG',
            'price'    => '5.185,10',
            'change'   => '-678,67',
            'pct'      => -11.57,
            'verified' => true,
        ],
        [
            'label'    => 'BBCA',
            'price'    => '5.400',
            'change'   => '-700',
            'pct'      => -11.48,
            'verified' => false,   // estimasi
        ],
        [
            'label'    => 'BBRI',
            'price'    => '2.730',
            'change'   => '-350',
            'pct'      => -11.36,
            'verified' => false,
        ],
        [
            'label'    => 'BMRI',
            'price'    => '3.500',
            'change'   => '-450',
            'pct'      => -11.39,
            'verified' => false,
        ],
        [
            'label'    => 'ASII',
            'price'    => '4.190',
            'change'   => '-590',
            'pct'      => -12.34,
            'verified' => true,
        ],
        [
            'label'    => 'USD/IDR',
            'price'    => '18.027',
            'change'   => '',
            'pct'      => 0,
            'verified' => true,
        ],
    ],

    /* ------------------------------------------------------------------ */
    /* Harga saham terverifikasi (data nyata dari sumber terpercaya)        */
    /* ------------------------------------------------------------------ */
    'verified_quotes' => [
        'ASII.JK'  => ['close' => 4190,  'change' => -590,  'pct' => -12.34, 'prev_close' => 4780],
        'HRTA.JK'  => ['close' => 1615,  'change' => -285,  'pct' => -15.00, 'prev_close' => 1900],
        'ESSA.JK'  => ['close' => 476,   'change' => -84,   'pct' => -15.00, 'prev_close' => 560],
        'PGAS.JK'  => ['close' => 1190,  'change' => -210,  'pct' => -15.00, 'prev_close' => 1400],
    ],

    /* ------------------------------------------------------------------ */
    /* Harga saham estimasi (badge "Estimasi" di UI)                        */
    /* ------------------------------------------------------------------ */
    'estimated_quotes' => [
        'BBCA.JK'  => ['close' => 5400,  'change' => -700,  'pct' => -11.48, 'prev_close' => 6100],
        'BMRI.JK'  => ['close' => 3500,  'change' => -450,  'pct' => -11.39, 'prev_close' => 3950],
        'BBRI.JK'  => ['close' => 2730,  'change' => -350,  'pct' => -11.36, 'prev_close' => 3080],
        'BBNI.JK'  => ['close' => 3010,  'change' => -390,  'pct' => -11.47, 'prev_close' => 3400],
    ],
];
