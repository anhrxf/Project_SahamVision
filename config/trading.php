<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Perilaku Trading Per Kategori Instrumen
    |--------------------------------------------------------------------------
    | 'long_only'  : Saham IDX (hanya beli, TP, cut loss. Tidak ada short selling).
    | 'long_short' : Forex & Komoditas (dapat BUY dan SELL).
    */
    'categories' => [
        'idx'        => 'long_only',
        'forex'      => 'long_short',
        'commodity'  => 'long_short',
        'crypto'     => 'long_short',
        'us_stock'   => 'long_only',
    ],
];
