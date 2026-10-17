<?php
use App\Models\Stock;
$stocks = Stock::whereIn('symbol', ['MERI.JK','SMGA.JK'])->get(['symbol','name','data_source','board','listing_date']);
foreach ($stocks as $s) {
    echo $s->symbol . ' | ' . $s->name . ' | ' . $s->data_source . ' | ' . $s->board . ' | ' . $s->listing_date . PHP_EOL;
}
echo 'Total IDX aktif: ' . Stock::where('is_active', true)->where('category','idx')->count() . PHP_EOL;
