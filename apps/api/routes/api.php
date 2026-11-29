<?php

use App\Http\Controllers\Api\Public\OrderController;
use App\Http\Controllers\Api\Public\SiteController;
use Illuminate\Support\Facades\Route;

// API pública: lida pelos sites em Astro. Contrato em docs/api/public-v1.yaml.
Route::prefix('public/v1')->middleware('throttle:public-api')->group(function () {
    Route::get('sites/{host}', SiteController::class)
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.sites.show');

    Route::get('sites/{host}/tables/{label}', [OrderController::class, 'table'])
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.tables.show');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('public.orders.show');
    Route::get('table-sessions/{session}', [OrderController::class, 'session'])->name('public.sessions.show');
});

// Criar pedidos tem um limite próprio, por IP do cliente (o Astro reencaminha o IP real).
Route::prefix('public/v1')->middleware('throttle:public-orders')->group(function () {
    Route::post('sites/{host}/orders', [OrderController::class, 'store'])
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.orders.store');
});
