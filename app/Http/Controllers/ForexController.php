<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Signal;
use App\Services\TwelveDataService;
use App\Services\BybitService;
use App\Services\ConfluenceSignalEngine;
use Illuminate\Http\Request;
use Carbon\Carbon;

class ForexController extends Controller
{
    public function index(Request $request)
    {
        $group = $request->get('group', 'all');
        $q = trim($request->get('q', ''));
        $sort = $request->get('sort', 'group');

        $query = Stock::whereIn('category', ['forex', 'commodity'])
            ->where('is_active', true);

        if ($group !== 'all' && !empty($group)) {
            $query->where('currency_group', $group);
        }

        if (!empty($q)) {
            $cleanQ = strtoupper(str_replace(['/', '-', ' '], '', $q));
            $query->where(function ($w) use ($q, $cleanQ) {
                $w->where('symbol', 'like', "%{$cleanQ}%")
                  ->orWhere('provider_symbol', 'like', "%{$q}%")
                  ->orWhere('name', 'like', "%{$q}%");
            });
        }

        match ($sort) {
            'symbol_asc'  => $query->orderBy('symbol', 'asc'),
            'symbol_desc' => $query->orderBy('symbol', 'desc'),
            'pips_desc'   => $query->orderBy('change_percent', 'desc'),
            'pips_asc'    => $query->orderBy('change_percent', 'asc'),
            default       => $query->orderBy('currency_group', 'asc')->orderBy('symbol', 'asc'),
        };

        $pairs = $query->paginate(30)->withQueryString();

        // Hitung jumlah per grup
        $counts = [
            'all'          => Stock::whereIn('category', ['forex', 'commodity'])->where('is_active', true)->count(),
            'Major'        => Stock::where('category', 'forex')->where('currency_group', 'Major')->count(),
            'Minor'        => Stock::where('category', 'forex')->where('currency_group', 'Minor')->count(),
            'Exotic'       => Stock::where('category', 'forex')->where('currency_group', 'Exotic')->count(),
            'Exotic-Cross' => Stock::where('category', 'forex')->where('currency_group', 'Exotic-Cross')->count(),
            'Metals'       => Stock::where('currency_group', 'Metals')->count(),
        ];

        $isMarketOpen = ! now()->isWeekend();

        return view('forex.index', compact('pairs', 'group', 'q', 'sort', 'counts', 'isMarketOpen'));
    }

    public function show(string $slug, BybitService $bybit, TwelveDataService $twelveData, ConfluenceSignalEngine $signalEngine)
    {
        $clean = strtoupper(str_replace(['/', '-', ' '], '', $slug));
        $providerCandidate = str_contains($slug, '/')
            ? strtoupper($slug)
            : (strlen($clean) === 6 ? substr($clean, 0, 3) . '/' . substr($clean, 3) : $slug);

        $stock = Stock::whereIn('category', ['forex', 'commodity'])
            ->where(function ($q) use ($clean, $slug, $providerCandidate) {
                $q->where('symbol', $clean)
                  ->orWhere('provider_symbol', $slug)
                  ->orWhere('provider_symbol', $providerCandidate)
                  ->orWhere('provider_symbol', str_replace('-', '/', $slug));
            })
            ->firstOrFail();

        // Coba ambil dari Bybit API terlebih dahulu, fallback ke Twelve Data
        $quote = $bybit->quote($stock->symbol)
            ?? $twelveData->quote($stock->provider_symbol ?? $stock->symbol);

        // Perbarui harga terakhir di DB jika didapat
        if (isset($quote['price']) && $quote['price'] > 0) {
            $stock->update([
                'current_price'  => $quote['price'],
                'previous_close' => $quote['prev_close'] ?? $stock->previous_close,
                'change_price'   => $quote['change'] ?? $stock->change_price,
                'change_percent' => $quote['pct'] ?? $stock->change_percent,
                'data_source'    => $quote['data_source'] ?? $stock->data_source,
            ]);
        }

        // Ambil atau regenerasi sinyal
        $signal = Signal::where('stock_id', $stock->id)->latest()->first();
        if (! $signal) {
            $signalData = $signalEngine->analyzeStock($stock);
            $signal = Signal::create(array_merge($signalData, [
                'stock_id'   => $stock->id,
                'created_at' => now(),
            ]));
        }

        $isMetal = str_starts_with($stock->symbol, 'XAU') || str_starts_with($stock->symbol, 'XAG') || $stock->category === 'commodity';
        $isJpy = str_contains($stock->provider_symbol ?? $stock->symbol, 'JPY');
        $decimals = $isMetal ? 2 : ($isJpy ? 3 : 5);
        $pipSize = (float) ($stock->pip_size ?: ($isJpy || $isMetal ? 0.01 : 0.0001));

        $isMarketOpen = ! now()->isWeekend();

        return view('forex.show', compact('stock', 'quote', 'signal', 'decimals', 'pipSize', 'isMarketOpen', 'isMetal', 'isJpy'));
    }
}
