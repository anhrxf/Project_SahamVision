<?php

use App\Services\MarketStatus;
use App\Services\MarketStatusService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

if (! function_exists('market_status')) {
    function market_status($time = null): MarketStatus
    {
        $carbon = null;
        if ($time instanceof CarbonInterface) {
            $carbon = $time;
        } elseif (is_string($time) && ! empty($time)) {
            $carbon = Carbon::parse($time, MarketStatusService::TIMEZONE);
        }

        return MarketStatusService::getStatus($carbon);
    }
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
