<?php

use App\Http\Controllers\Api\Public\OrderController;
use App\Http\Controllers\Api\Public\PaymentController;
use App\Http\Controllers\Api\Public\SiteController;
use App\Http\Controllers\StripeWebhookController;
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
    Route::get('table-sessions/{session}/bill', [PaymentController::class, 'bill'])->name('public.sessions.bill');
    Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('public.payments.show');
    Route::get('sites/{host}/slots', [\App\Http\Controllers\Api\Public\ReservationController::class, 'slots'])
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.slots');
    Route::get('sites/{host}/icon/{size}', \App\Http\Controllers\Api\Public\AppIconController::class)
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->whereNumber('size')
        ->name('public.icon');
    Route::get('reservations/{reservation}', [\App\Http\Controllers\Api\Public\ReservationController::class, 'show'])->name('public.reservations.show');
    Route::post('payments/{payment}/simulate', [PaymentController::class, 'simulate'])->name('public.payments.simulate');
});

// Criar pedidos tem um limite próprio, por IP do cliente (o Astro reencaminha o IP real).
Route::prefix('public/v1')->middleware('throttle:public-orders')->group(function () {
    Route::post('sites/{host}/orders', [OrderController::class, 'store'])
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.orders.store');
    Route::post('table-sessions/{session}/payments', [PaymentController::class, 'store'])->name('public.payments.store');
    Route::post('orders/{order}/payments', [PaymentController::class, 'order'])->name('public.orders.payments');
    Route::post('sites/{host}/reservations', [\App\Http\Controllers\Api\Public\ReservationController::class, 'store'])
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.reservations.store');
    Route::post('reservations/{reservation}/cancel', [\App\Http\Controllers\Api\Public\ReservationController::class, 'cancel'])->name('public.reservations.cancel');
    Route::post('table-sessions/{session}/outside', [PaymentController::class, 'outside'])->name('public.payments.outside');
});

// Avisos do Stripe (contas ligadas). Assinatura verificada no controlador.
Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');
Route::post('stripe/billing-webhook', \App\Http\Controllers\StripeBillingWebhookController::class)->name('stripe.billing-webhook');

// Página pública (qmenu.pt): "Pedir apresentação".
Route::post('public/v1/demo-requests', [\App\Http\Controllers\Api\Public\DemoRequestController::class, 'store'])
    ->middleware('throttle:demo-requests')
    ->name('public.demo-requests.store');

// Consentimento para promoções por WhatsApp: limite próprio, para não gastar o dos pedidos à mesa.
Route::post('public/v1/sites/{host}/whatsapp', [\App\Http\Controllers\Api\Public\WhatsappController::class, 'store'])
    ->where('host', '[A-Za-z0-9.\-:]+')
    ->middleware('throttle:whatsapp')
    ->name('public.whatsapp.store');

// "Chamar empregado" no menu à mesa: limite próprio.
Route::post('public/v1/sites/{host}/tables/{label}/call', [\App\Http\Controllers\Api\Public\WaiterCallController::class, 'store'])
    ->where('host', '[A-Za-z0-9.\-:]+')
    ->middleware('throttle:waiter')
    ->name('public.waiter-call.store');
