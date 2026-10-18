<?php

/**
 * Konfigurasi Jam Bursa & Hari Libur Bursa Efek Indonesia (BEI / IDX).
 * Hanya memuat aturan jadwal, tanpa snapshot harga statis atau data simulasi.
 */
return [

    'timezone' => 'Asia/Jakarta',

    'orderbook_levels' => 10,

    /*
    |--------------------------------------------------------------------------
    | Default IHSG Snapshot (Fallback Kosong / Aman)
    |--------------------------------------------------------------------------
    */
    'ihsg' => [
        'pct' => 0.0,
        'breadth_up' => 0,
        'breadth_down' => 0,
        'breadth_unchanged' => 0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Hari Libur Bursa (IDX)
    |--------------------------------------------------------------------------
    */
    'holidays' => [
        // 2025
        '2025-01-01', // Tahun Baru 2025 Masehi
        '2025-01-27', // Isra Mikraj
        '2025-01-29', // Tahun Baru Imlek 2576
        '2025-03-28', // Cuti Bersama Idul Fitri
        '2025-03-29', // Hari Suci Nyepi
        '2025-03-31', // Idul Fitri 1446 H
        '2025-04-01', // Idul Fitri 1446 H
        '2025-04-02', // Cuti Bersama Idul Fitri
        '2025-04-03', // Cuti Bersama Idul Fitri
        '2025-04-04', // Cuti Bersama Idul Fitri
        '2025-04-07', // Cuti Bersama Idul Fitri
        '2025-04-18', // Wafat Isa Almasih
        '2025-05-01', // Hari Buruh Internasional
        '2025-05-12', // Hari Raya Waisak
        '2025-05-29', // Kenaikan Isa Almasih
        '2025-06-01', // Hari Lahir Pancasila
        '2025-06-06', // Hari Raya Idul Adha 1446 H
        '2025-06-27', // Tahun Baru Islam 1447 H
        '2025-08-17', // Hari Kemerdekaan RI
        '2025-09-05', // Maulid Nabi Muhammad SAW
        '2025-12-25', // Hari Raya Natal
        '2025-12-26', // Cuti Bersama Natal

        // 2026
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

    /*
    |--------------------------------------------------------------------------
    | Sesi Perdagangan BEI (WIB)
    |--------------------------------------------------------------------------
    */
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
];
